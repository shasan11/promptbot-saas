<?php

namespace App\Services\Knowledge\Retrieval;

use App\Contracts\Knowledge\VectorStoreInterface;
use App\Models\Knowledge\KnowledgeBase;
use App\Models\Knowledge\KnowledgeChunk;
use App\Services\Knowledge\Data\RetrievalQuery;
use Illuminate\Database\Query\Builder;

/**
 * Exact nearest-neighbour search over vectors stored in the tenant's own MySQL
 * database.
 *
 * PromptBot runs on MySQL, so pgvector is not available. Rather than bolt on a
 * separate vector database that every install would then have to operate, this
 * driver streams the *permission-filtered* candidate set and scores it in PHP.
 *
 * The trade-off, stated honestly:
 *   + exact results — no approximate-index recall loss, no index to rebuild
 *   + no extra infrastructure, and vectors inherit tenant DB isolation for free
 *   − cost is linear in candidates. Roughly 1536-dim float32 at ~20k candidates
 *     is tens of milliseconds; it is not viable at millions.
 *
 * `knowledge.vector_store.max_candidates` bounds the work per query. Past that
 * scale, implement VectorStoreInterface against Qdrant/pgvector — nothing above
 * this class knows which driver is in use.
 *
 * Security note: the metadata filters are applied in the SQL that selects
 * candidates, not to the scored output. A chunk the actor may not read is never
 * loaded, never scored, and cannot influence result counts or timing.
 */
class DatabaseVectorStore implements VectorStoreInterface
{
    public function search(RetrievalQuery $query, array $queryVector, int $limit, KnowledgeBase $embeddingBase): array
    {
        if ($queryVector === [] || $query->isEmptyScope()) {
            return [];
        }

        $dimensions = count($queryVector);
        $candidates = $this->candidateQuery($query, $embeddingBase);
        // Cosine similarity reduces to a dot product once both sides are unit
        // length, so the query vector is normalised once here rather than
        // dividing by its magnitude for every candidate.
        $normalisedQuery = $this->normalise($queryVector);

        $scanSize = (int) config('knowledge.vector_store.scan_chunk_size');
        $maxCandidates = (int) config('knowledge.vector_store.max_candidates');

        $heap = [];
        $scanned = 0;
        $lastId = 0;

        while ($scanned < $maxCandidates) {
            $rows = (clone $candidates)
                ->where('knowledge_chunks.id', '>', $lastId)
                ->orderBy('knowledge_chunks.id')
                ->limit(min($scanSize, $maxCandidates - $scanned))
                ->get(['knowledge_chunks.id', 'knowledge_chunks.embedding']);

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                $lastId = (int) $row->id;
                $scanned++;

                $vector = KnowledgeChunk::unpackVector($this->readBlob($row->embedding));

                if (count($vector) !== $dimensions) {
                    continue;
                }

                $score = $this->dot($normalisedQuery, $vector);
                $heap[] = ['chunk_id' => (int) $row->id, 'score' => $score];
            }

            if ($rows->count() < $scanSize) {
                break;
            }
        }

        usort($heap, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return array_slice($heap, 0, $limit);
    }

    /**
     * The candidate set: everything the actor may read, that is live, embedded,
     * and in its effective window. Every restriction is expressed here.
     */
    private function candidateQuery(RetrievalQuery $query, KnowledgeBase $embeddingBase): Builder
    {
        $builder = ChunkSearchScope::candidates($query)->whereNotNull('knowledge_chunks.embedding');

        foreach (['embedding_provider', 'embedding_model', 'embedding_dimensions', 'embedding_version'] as $field) {
            $builder->where("knowledge_bases.{$field}", $embeddingBase->{$field})
                ->whereColumn("knowledge_chunks.{$field}", "knowledge_bases.{$field}");
        }

        return $builder;
    }

    public function countStaleVectors(int $knowledgeBaseId, string $signature): int
    {
        [$provider, $model, $dimensions, $version] = array_pad(explode(':', $signature), 4, null);

        return KnowledgeChunk::query()
            ->where('knowledge_base_id', $knowledgeBaseId)
            ->where(fn ($q) => $q
                ->where('embedding_provider', '!=', $provider)
                ->orWhere('embedding_model', '!=', $model)
                ->orWhere('embedding_dimensions', '!=', (int) $dimensions)
                ->orWhere('embedding_version', '!=', (int) ltrim((string) $version, 'v'))
                ->orWhereNull('embedding'))
            ->count();
    }

    public function name(): string
    {
        return 'database';
    }

    /** PDO may hand back a stream for a BLOB depending on driver settings. */
    private function readBlob(mixed $value): ?string
    {
        if (is_resource($value)) {
            return stream_get_contents($value) ?: null;
        }

        return is_string($value) ? $value : null;
    }

    /** @param  array<int, float>  $vector  @return array<int, float> */
    private function normalise(array $vector): array
    {
        $magnitude = 0.0;

        foreach ($vector as $value) {
            $magnitude += $value * $value;
        }

        $magnitude = sqrt($magnitude);

        if ($magnitude <= 0.0) {
            return $vector;
        }

        foreach ($vector as $i => $value) {
            $vector[$i] = $value / $magnitude;
        }

        return $vector;
    }

    /**
     * Dot product against an already-normalised query vector.
     *
     * Stored vectors are normalised at write time by every provider we ship, but
     * a third-party provider might not be, so the candidate's magnitude is
     * folded in here — that keeps this a true cosine rather than assuming a
     * property the interface does not require.
     *
     * @param  array<int, float>  $query
     * @param  array<int, float>  $candidate
     */
    private function dot(array $query, array $candidate): float
    {
        $dot = 0.0;
        $candidateMagnitude = 0.0;

        foreach ($query as $i => $value) {
            $other = $candidate[$i];
            $dot += $value * $other;
            $candidateMagnitude += $other * $other;
        }

        $candidateMagnitude = sqrt($candidateMagnitude);

        return $candidateMagnitude > 0.0 ? $dot / $candidateMagnitude : 0.0;
    }
}
