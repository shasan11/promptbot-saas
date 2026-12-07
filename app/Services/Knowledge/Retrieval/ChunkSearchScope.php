<?php

namespace App\Services\Knowledge\Retrieval;

use App\Enums\Knowledge\DocumentStatus;
use App\Enums\Knowledge\KnowledgeBaseStatus;
use App\Models\Knowledge\KnowledgeArticle;
use App\Models\Knowledge\KnowledgeBase;
use App\Models\Knowledge\KnowledgeChunk;
use App\Models\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeFaq;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Knowledge\KnowledgeWebsitePage;
use App\Services\Knowledge\Data\RetrievalQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ChunkSearchScope
{
    public const ACTIVE_BASE_STATUSES = [
        KnowledgeBaseStatus::Active->value,
        KnowledgeBaseStatus::Processing->value,
        KnowledgeBaseStatus::Warning->value,
    ];

    public static function candidates(RetrievalQuery $query): Builder
    {
        $builder = DB::table('knowledge_chunks')
            ->join('knowledge_bases', 'knowledge_bases.id', '=', 'knowledge_chunks.knowledge_base_id')
            ->whereIn('knowledge_chunks.knowledge_base_id', $query->knowledgeBaseIds)
            ->where('knowledge_chunks.is_retrievable', true)
            ->where('knowledge_chunks.embedding_status', KnowledgeChunk::EMBEDDING_READY)
            ->whereNull('knowledge_bases.deleted_at')
            ->whereIn('knowledge_bases.status', self::ACTIVE_BASE_STATUSES)
            ->whereNotExists(fn (Builder $document) => $document->from('knowledge_documents')
                ->whereColumn('knowledge_documents.id', 'knowledge_chunks.knowledge_document_id')
                ->where('knowledge_documents.status', DocumentStatus::Archived->value));

        if ($query->allowedCollectionIds !== null) {
            $builder->whereIn('knowledge_chunks.knowledge_collection_id', $query->allowedCollectionIds);
        }

        if ($query->collectionScopes) {
            $builder->where(function (Builder $scope) use ($query): void {
                $scope->whereNotIn('knowledge_chunks.knowledge_base_id', array_keys($query->collectionScopes));

                foreach ($query->collectionScopes as $baseId => $collectionIds) {
                    $scope->orWhere(fn (Builder $base) => $base
                        ->where('knowledge_chunks.knowledge_base_id', $baseId)
                        ->whereIn('knowledge_chunks.knowledge_collection_id', $collectionIds));
                }
            });
        }

        if ($query->sourceIds) {
            $builder->whereIn('knowledge_chunks.knowledge_source_id', $query->sourceIds);
        }

        if ($query->language) {
            $builder->where(fn (Builder $q) => $q
                ->where('knowledge_chunks.language', $query->language)
                ->orWhereNull('knowledge_chunks.language'));
        }

        if ($query->excludeExpired) {
            $now = now();
            $builder
                ->where(fn (Builder $q) => $q->whereNull('knowledge_chunks.effective_from')->orWhere('knowledge_chunks.effective_from', '<=', $now))
                ->where(fn (Builder $q) => $q->whereNull('knowledge_chunks.effective_until')->orWhere('knowledge_chunks.effective_until', '>=', $now));
        }

        if ($query->tags) {
            $builder->whereExists(function (Builder $tags) use ($query): void {
                $tags->from('knowledge_taggables')
                    ->join('knowledge_tags', 'knowledge_tags.id', '=', 'knowledge_taggables.knowledge_tag_id')
                    ->whereIn('knowledge_tags.slug', $query->tags)
                    ->where(function (Builder $owners): void {
                        foreach ([
                            'knowledge_base_id' => KnowledgeBase::class,
                            'knowledge_source_id' => KnowledgeSource::class,
                            'knowledge_document_id' => KnowledgeDocument::class,
                            'knowledge_website_page_id' => KnowledgeWebsitePage::class,
                            'knowledge_faq_id' => KnowledgeFaq::class,
                            'knowledge_article_id' => KnowledgeArticle::class,
                        ] as $column => $model) {
                            $owners->orWhere(fn (Builder $owner) => $owner
                                ->whereColumn('knowledge_taggables.taggable_id', "knowledge_chunks.{$column}")
                                ->where('knowledge_taggables.taggable_type', (new $model)->getMorphClass()));
                        }
                    });
            });
        }

        return $builder;
    }
}
