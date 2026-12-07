<?php

namespace App\Services\Connections;

use App\Enums\Knowledge\DocumentStatus;
use App\Enums\Knowledge\ProcessingStage;
use App\Enums\Knowledge\SourceType;
use App\Jobs\Knowledge\ProcessKnowledgeDocumentJob;
use App\Models\Connections\DataSource;
use App\Models\Knowledge\KnowledgeBase;
use App\Models\Knowledge\KnowledgeChunk;
use App\Models\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Knowledge\Support\ContentNormaliser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Puts the text a connector synced (Drive files, Notion pages, GitHub docs)
 * into the knowledge base chosen on the data source.
 *
 * Each data source gets one "Integration" knowledge source. Each synced item
 * becomes a document there, keyed by its provider ID, and runs the same
 * extraction, chunking and embedding pipeline as an uploaded file. An item
 * whose text has not changed is left alone; an item the provider reports as
 * deleted stops being used in answers.
 */
class ConnectionKnowledgeIngestionService
{
    public const KIND = KnowledgeDocument::KIND_CONNECTION_ITEM;

    /** Text beyond this is cut, so one huge file cannot fill the knowledge base. */
    private const MAX_TEXT_BYTES = 2_000_000;

    /**
     * @param  array<int, array{external_id: string, title: string, text: string, url?: ?string}>  $documents
     * @param  array<int, string>  $deletedExternalIds
     * @return array{created: int, updated: int, unchanged: int, withdrawn: int}
     */
    public function ingest(DataSource $dataSource, array $documents, array $deletedExternalIds = []): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'withdrawn' => 0];
        $knowledgeBase = $this->knowledgeBase($dataSource);

        if (! $knowledgeBase) {
            return $counts;
        }

        $source = $this->source($dataSource, $knowledgeBase);

        foreach ($documents as $item) {
            $text = ContentNormaliser::normalise(mb_strcut((string) ($item['text'] ?? ''), 0, self::MAX_TEXT_BYTES));

            if (trim($text) === '' || blank($item['external_id'] ?? null)) {
                continue;
            }

            $externalId = (string) $item['external_id'];
            $hash = ContentNormaliser::hash($text);
            $document = $this->find($source, $externalId);
            $title = Str::limit((string) ($item['title'] ?? $externalId), 200, '');
            $url = $item['url'] ?? null;
            $previous = $document?->structure['connection_item'] ?? [];

            if ($document && ($previous['text_hash'] ?? null) === $hash && ($previous['url'] ?? null) === $url
                && $document->title === $title && $document->status !== DocumentStatus::Archived) {
                $counts['unchanged']++;

                continue;
            }

            $isNew = $document === null;
            $document ??= new KnowledgeDocument;

            $document->forceFill([
                'knowledge_base_id' => $knowledgeBase->id,
                'knowledge_source_id' => $source->id,
                'knowledge_collection_id' => $source->knowledge_collection_id,
                'kind' => self::KIND,
                'title' => $title,
                'extracted_text' => $text,
                // Cleared so the pipeline re-chunks the changed text.
                'content_hash' => null,
                'structure' => [
                    'connection_item' => [
                        'connection_id' => $dataSource->connection_id,
                        'data_source_id' => $dataSource->id,
                        'external_id' => $externalId,
                        'url' => $url,
                        'text_hash' => $hash,
                    ],
                ],
                'status' => DocumentStatus::Queued->value,
                'current_stage' => ProcessingStage::Uploaded->value,
            ]);

            if ($isNew) {
                $document->uuid = (string) Str::uuid();
            }

            $document->save();
            ProcessKnowledgeDocumentJob::dispatch($document->id)->afterCommit();
            $counts[$isNew ? 'created' : 'updated']++;
        }

        foreach ($deletedExternalIds as $externalId) {
            if ($document = $this->find($source, (string) $externalId)) {
                DB::transaction(function () use ($document): void {
                    $document->forceFill(['status' => DocumentStatus::Archived])->save();
                    KnowledgeChunk::query()->where('owner_key', $document->chunkOwnerKey())->update(['is_retrievable' => false]);
                });
                $counts['withdrawn']++;
            }
        }

        return $counts;
    }

    public function knowledgeBase(DataSource $dataSource): ?KnowledgeBase
    {
        $id = $dataSource->configuration['knowledge_base_id'] ?? null;

        return $id ? KnowledgeBase::query()->find($id) : null;
    }

    private function source(DataSource $dataSource, KnowledgeBase $knowledgeBase): KnowledgeSource
    {
        $source = KnowledgeSource::query()
            ->where('knowledge_base_id', $knowledgeBase->id)
            ->where('source_type', SourceType::Integration->value)
            ->where('configuration->data_source_id', $dataSource->id)
            ->first();

        return $source ?? KnowledgeSource::create([
            'knowledge_base_id' => $knowledgeBase->id,
            'source_type' => SourceType::Integration,
            'name' => mb_substr($dataSource->name, 0, 200),
            'description' => 'Synced from a connection data source.',
            'configuration' => ['connection_id' => $dataSource->connection_id, 'data_source_id' => $dataSource->id],
            'status' => 'ready',
            'priority' => 'normal',
            // The connection's own schedule runs the sync.
            'sync_frequency' => 'manual',
            'created_by' => $dataSource->created_by,
        ]);
    }

    private function find(KnowledgeSource $source, string $externalId): ?KnowledgeDocument
    {
        return KnowledgeDocument::query()
            ->where('knowledge_source_id', $source->id)
            ->where('kind', self::KIND)
            ->where('structure->connection_item->external_id', $externalId)
            ->first();
    }
}
