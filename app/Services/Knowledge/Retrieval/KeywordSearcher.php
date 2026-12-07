<?php

namespace App\Services\Knowledge\Retrieval;

use App\Services\Knowledge\Data\RetrievalQuery;
use Illuminate\Database\QueryException;

class KeywordSearcher
{
    /** @return array<int, array{chunk_id: int, score: float}> */
    public function search(RetrievalQuery $query, int $limit): array
    {
        if ($query->isEmptyScope()) {
            return [];
        }

        $words = preg_split('/[^\p{L}\p{M}\p{N}_]+/u', mb_strtolower($query->normalisedQuery()), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_slice(array_unique(array_filter($words, fn (string $word) => mb_strlen(trim($word, '_')) >= 3)), 0, 32);

        if ($words === []) {
            return [];
        }

        $terms = implode(' ', array_map(fn (string $word) => '"'.$word.'"', $words));
        $candidates = ChunkSearchScope::candidates($query);

        if (! in_array($candidates->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $this->likeFallback($query, $words, $limit);
        }

        try {
            $rows = $candidates
                ->selectRaw(
                    'knowledge_chunks.id as chunk_id, MATCH(knowledge_chunks.content) AGAINST (? IN BOOLEAN MODE) as relevance',
                    [$terms]
                )
                ->whereRaw('MATCH(knowledge_chunks.content) AGAINST (? IN BOOLEAN MODE)', [$terms])
                ->orderByDesc('relevance')
                ->orderBy('knowledge_chunks.id')
                ->limit($limit)
                ->get();
        } catch (QueryException $exception) {
            // MySQL raises 1191 when the required full-text index is missing.
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1191) {
                throw $exception;
            }

            return $this->likeFallback($query, $words, $limit);
        }

        // Map full-text relevance onto 0..1 independently of other results.
        $k = max(0.0001, (float) config('knowledge.retrieval.keyword_saturation', 1.0));

        if ($rows->contains(fn ($row) => ! is_finite((float) $row->relevance) || (float) $row->relevance <= 0.0)) {
            // An invalid full-text score would make fusion misorder valid semantic hits.
            return $this->likeFallback($query, $words, $limit);
        }

        return $rows->map(fn ($row) => [
            'chunk_id' => (int) $row->chunk_id,
            'score' => (float) $row->relevance / ((float) $row->relevance + $k),
        ])->all();
    }

    /**
     * @param  array<int, string>  $words
     * @return array<int, array{chunk_id: int, score: float}>
     */
    private function likeFallback(RetrievalQuery $query, array $words, int $limit): array
    {
        $patterns = array_map(fn (string $word) => '%'.str_replace('_', '!_', $word).'%', array_slice($words, 0, 8));
        $match = "LOWER(knowledge_chunks.content) LIKE ? ESCAPE '!'";
        $score = implode(' + ', array_fill(0, count($patterns), "CASE WHEN {$match} THEN 1 ELSE 0 END"));

        // Rank before limiting so older partial matches cannot fill the pool.
        return ChunkSearchScope::candidates($query)
            ->selectRaw("knowledge_chunks.id as chunk_id, ({$score}) as matches", $patterns)
            ->whereRaw('('.implode(' OR ', array_fill(0, count($patterns), $match)).')', $patterns)
            ->orderByDesc('matches')
            ->orderBy('knowledge_chunks.id')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'chunk_id' => (int) $row->chunk_id,
                // A match on every substring is still only a lexical signal.
                'score' => 0.99 * ((int) $row->matches / count($patterns)),
            ])->all();
    }
}
