<?php

namespace App\Services\AI\Response;

use App\Enums\AI\CustomerIntent;
use App\Enums\AI\KnowledgePolicy;

/**
 * Decides whether one message should trigger knowledge retrieval, and what to
 * do with what comes back.
 *
 * This replaces `$ground = $operation === 'draft';` — a single line in
 * `InboxCopilotService` that made *every* autonomous customer reply a
 * grounded one. Its consequences were not subtle: a customer saying "thanks!"
 * caused a vector search, and under an Agent with `require_citations` the
 * empty result produced "I do not have enough verified workspace knowledge to
 * answer that reliably." in reply to a thank-you.
 *
 * The rule is that the *policy* decides what may be claimed and the *intent*
 * decides whether a lookup is worth doing. Neither alone is enough: strict
 * policy still should not search for "hi", and a factual question under Off
 * still must not be answered from thin air.
 */
class KnowledgeDecisionService
{
    /**
     * Whether to run retrieval for this message.
     *
     * Under Required the answer is yes for anything that is not pure
     * smalltalk — the policy exists precisely so that factual claims cannot
     * escape evidence, and "is this factual?" is a judgement the router makes
     * heuristically and can get wrong. Smalltalk is the one class it is
     * reliable on, and the one class where a lookup can add nothing.
     */
    public function shouldRetrieve(KnowledgePolicy $policy, CustomerIntent $intent): bool
    {
        if ($policy === KnowledgePolicy::Off) {
            return false;
        }

        // A greeting, a thank-you, a "got it" or an explicit request for a
        // human has no factual content to ground, under any policy.
        if ($intent->isSmalltalk() || $intent === CustomerIntent::HumanHandoffRequest) {
            return false;
        }

        // "Can you explain that more simply?" is answered from the transcript.
        // Searching for it retrieves whatever the *original* question matched,
        // which is at best redundant and at worst a different topic entirely.
        if ($intent === CustomerIntent::Clarification) {
            return false;
        }

        if ($policy === KnowledgePolicy::Required) {
            return true;
        }

        return $intent->warrantsRetrieval();
    }

    /**
     * Whether an empty or weak retrieval result should stop the answer.
     *
     * Only Required refuses. Optional deliberately continues: a customer
     * asking something off-topic deserves a natural reply that declines the
     * specific fact, not a canned "I have no knowledge" for the whole message.
     */
    public function mustRefuseWithoutEvidence(KnowledgePolicy $policy, CustomerIntent $intent): bool
    {
        if (! $policy->refusesWithoutEvidence()) {
            return false;
        }

        // Even under Required, a message with nothing factual in it is
        // answered conversationally rather than refused — refusing to say
        // "you're welcome" because no documents matched is the exact failure
        // this whole change exists to remove.
        return ! $intent->isSmalltalk() && $intent !== CustomerIntent::Clarification;
    }

    /**
     * Whether a retrieval result is strong enough to treat as evidence.
     *
     * The retrieval service already applies the knowledge base's similarity
     * threshold, so anything arriving here has passed admission. This is the
     * second question, which nothing asked before: is the best hit good enough
     * to *assert* from, or only good enough to look at.
     *
     * Weak context is not discarded — it is still given to the model — but it
     * is not allowed to be reported as high-confidence grounding, and under
     * Required it does not satisfy the evidence requirement.
     */
    public function isEvidenceStrong(?float $topScore, KnowledgePolicy $policy): bool
    {
        if ($topScore === null) {
            return false;
        }

        // Deliberately below the default 0.7 admission threshold: this is a
        // confidence label, not a second gate, and re-applying an equal or
        // higher bar here would silently discard hits the knowledge base's own
        // configuration chose to admit.
        return $topScore >= ($policy === KnowledgePolicy::Required ? 0.55 : 0.45);
    }

    /**
     * Maps a top retrieval score onto the 0–1 confidence carried on
     * `ResponseResult`, so analytics compares one scale rather than a mix of
     * 'high'/'medium'/'low' strings and raw cosine distances.
     */
    public function confidenceFor(?float $topScore, bool $knowledgeUsed): float
    {
        if (! $knowledgeUsed) {
            // A conversational reply is not low-confidence; it is confident
            // about something that needed no evidence. Reporting 0.0 here
            // would make every greeting look like a failed answer in
            // aggregate quality reporting.
            return 0.8;
        }

        return $topScore === null ? 0.3 : round(min(1.0, max(0.0, $topScore)), 4);
    }
}
