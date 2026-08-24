<?php

namespace App\Services\AI\Response;

use App\Enums\AI\CustomerIntent;

/**
 * Decides what kind of message the customer just sent, cheaply.
 *
 * This is the single home for logic that previously existed twice and
 * disagreed: `WebChatAutoReplyService::SMALLTALK_PATTERN` knew about
 * greetings but not human-handoff requests, while
 * `ConversationReplyOrchestrator::HUMAN_REQUEST_PATTERN` knew about handoff
 * but not greetings. A workspace that switched from the widget path to an
 * Agent therefore got a visibly different bot for the same "hi".
 *
 * Deliberately deterministic. Asking a model "is this a greeting?" costs a
 * full round trip to avoid a full round trip, and greetings are the one class
 * of message that regex genuinely handles well. Anything the patterns cannot
 * place returns `Unknown`, which behaves like a real question — the safe
 * direction to fail in, since a missed question is customer-visible and an
 * unnecessary lookup is not.
 */
class CustomerIntentRouter
{
    /**
     * Phrases that mean "stop talking to me, get me a person". Matched
     * conservatively — a false positive costs one unnecessary handoff, while
     * ignoring a real request is the single most frustrating thing a support
     * bot can do, so the trade is deliberately asymmetric.
     *
     * Moved from ConversationReplyOrchestrator so both engines share one
     * definition of what asking for a human looks like.
     */
    private const HUMAN_REQUEST = '/\b(speak|talk|chat)\s+(to|with)\s+(an?\s+)?(human|person|agent|someone|somebody|representative|rep)\b'
        .'|\b(real|live)\s+(human|person|agent)\b'
        .'|\b(human|agent)\s+please\b'
        .'|\bcustomer\s+(service|support)\s+(agent|rep|representative)\b'
        .'|\b(get|connect|transfer)\s+me\s+(to|with)\s+(an?\s+)?(human|person|agent)\b'
        .'|\bi\s+(need|want)\s+(to\s+(speak|talk)\s+(to|with)\s+)?(an?\s+)?(human|real\s+person|person|agent)\b/i';

    /**
     * A message that is *entirely* a greeting — "hi", "good morning" — but not
     * "hi, what is promptbot", which is a real question and must still reach
     * retrieval. Anchored at both ends for exactly that reason.
     */
    private const GREETING = '/^(hi+|hello+|hey+( there)?|hiya|yo|howdy|greetings'
        .'|good\s?(morning|afternoon|evening|day)'
        .'|is\s+(anyone|anybody)\s+there)[\s!.,?]*$/i';

    private const GRATITUDE = '/^(thanks?( you)?( so much| a lot| very much)?|thank\s?you|ty|thx|cheers'
        .'|appreciate\s?(it|that)|much\s+appreciated|perfect,?\s*thanks?)[\s!.,]*$/i';

    private const FAREWELL = '/^(bye|goodbye|good\s?bye|see\s?(ya|you)( later)?|take\s?care'
        .'|later|have\s+a\s+(good|nice|great)\s+(day|one|evening))[\s!.,]*$/i';

    /**
     * Content-free continuations. These carry no question and no facts, so
     * retrieving for them can only add noise; but unlike a greeting they are
     * mid-conversation, so the reply has to be aware of what came before.
     */
    private const ACKNOWLEDGEMENT = '/^(ok(ay)?|k|sure|alright|all\s?right|got\s?it|understood|i\s?see'
        .'|yes|yep|yeah|yup|no|nope|nah|fine|cool|nice|great|awesome|sounds?\s+good'
        .'|will\s+do|makes?\s+sense|right|indeed|please\s+continue|continue|go\s+on'
        .'|no\s+(thanks?|thank\s?you)|that\x27?s\s+all|nothing\s+else)[\s!.,]*$/i';

    /**
     * Requests to rephrase or expand on what the bot *just said*. The answer
     * lives in the transcript, not in the knowledge base, so retrieving for
     * these returns whatever the original question retrieved at best and
     * unrelated material at worst.
     */
    private const CLARIFICATION = '/^(what\s+do\s+you\s+mean|what\x27?s\s+that\s+mean'
        // Bare "can you explain?" with nothing after it.
        .'|((can|could)\s+you\s+)?(explain|clarify|elaborate|rephrase)'
        // ...or with an explicit backward reference and a short qualifier:
        // "can you explain that more simply". The referent is required, which
        // is what keeps "can you explain the refund policy" — a real question
        // with its own subject — out of this class and in retrieval.
        .'|((can|could)\s+you\s+)?(explain|clarify|rephrase|elaborate\s+on)\s+(that|it|this)(\s+\w+){0,4}'
        .'|(i\s+)?(don\x27?t|do\s+not)\s+understand|i\x27?m\s+confused'
        .'|say\s+that\s+again|come\s+again|huh|sorry)[\s!.,?]*$/i';

    /**
     * Verbs that ask the bot to *do* something rather than tell them
     * something. These need tools or a human, not a document lookup — but
     * they are also the shape most likely to need workspace context, so they
     * still warrant retrieval.
     */
    private const ACTION_REQUEST = '/\b(cancel|refund|reset|upgrade|downgrade|change|update|delete|close'
        .'|reschedule|book|order|return|exchange|unsubscribe|activate|deactivate)\s+'
        .'(my|the|our|this|that|an?)\s+\w+/i';

    /**
     * Signals that the message is asking about the business specifically:
     * its prices, policies, products, availability or procedures.
     */
    private const WORKSPACE_TOPIC = '/\b(pric(e|es|ing)|cost|costs|fee|fees|charge|billing|invoice|subscription'
        .'|plan|plans|tier|package'
        .'|polic(y|ies)|terms|refund|refunds|return|returns|warranty|guarantee|sla'
        .'|feature|features|include|includes|included|limit|limits|quota'
        .'|hours|availability|deliver(y|ies)|shipping|trial|discount|integration|api)\b/i';

    /** Anything shaped like a question is treated as one. */
    private const QUESTION_SHAPE = '/\?|^(what|how|when|where|which|who|why|can|could|do|does|did|is|are|will|would|should|may|might|has|have)\b/i';

    /**
     * @param  string  $message  The customer's raw text.
     */
    public function classify(string $message): CustomerIntent
    {
        $trimmed = trim(preg_replace('/\s+/u', ' ', $message) ?? '');

        if ($trimmed === '') {
            return CustomerIntent::Unknown;
        }

        // Asking for a human is checked first and against the *whole* message
        // rather than anchored: "this isn't working, can I talk to a person?"
        // is a handoff request even though it also contains a complaint.
        if (preg_match(self::HUMAN_REQUEST, $trimmed)) {
            return CustomerIntent::HumanHandoffRequest;
        }

        // Anchored patterns from here down. Order matters only where two could
        // both match a bare phrase ("no thanks" reads as either gratitude or
        // an acknowledgement, and both are treated identically downstream).
        return match (true) {
            (bool) preg_match(self::GRATITUDE, $trimmed) => CustomerIntent::Gratitude,
            (bool) preg_match(self::FAREWELL, $trimmed) => CustomerIntent::Farewell,
            (bool) preg_match(self::GREETING, $trimmed) => CustomerIntent::Greeting,
            (bool) preg_match(self::CLARIFICATION, $trimmed) => CustomerIntent::Clarification,
            (bool) preg_match(self::ACKNOWLEDGEMENT, $trimmed) => CustomerIntent::Acknowledgement,
            (bool) preg_match(self::ACTION_REQUEST, $trimmed) => CustomerIntent::ActionRequest,
            $this->looksFactual($trimmed) => CustomerIntent::FactualWorkspaceQuestion,
            default => CustomerIntent::Unknown,
        };
    }

    /**
     * True when the message is asking the business about itself.
     *
     * Requires question shape *or* a workspace topic term rather than both:
     * "refund policy" is not a question grammatically and is unambiguously a
     * knowledge lookup, while "how do I get started?" names no topic term and
     * is still one.
     */
    private function looksFactual(string $message): bool
    {
        return (bool) preg_match(self::QUESTION_SHAPE, $message)
            || (bool) preg_match(self::WORKSPACE_TOPIC, $message);
    }

    /**
     * A correct, zero-cost reply for the intents that do not need a model.
     *
     * Returns null for everything else, which is the signal to generate. The
     * wording here is the neutral baseline; the caller applies the profile's
     * greeting style through `BotBehaviorProfile`, so a formal profile and a
     * casual one do not both say the same sentence.
     */
    public function deterministicReply(CustomerIntent $intent): ?string
    {
        return match ($intent) {
            CustomerIntent::Greeting => 'Hi! How can I help you today?',
            CustomerIntent::Gratitude => "You're welcome! Is there anything else I can help with?",
            CustomerIntent::Farewell => 'Take care! Reach out any time if you have more questions.',
            CustomerIntent::Acknowledgement => 'Got it. Let me know if there is anything else I can help with.',
            default => null,
        };
    }

    /** Kept as a named check because escalation reads better than an enum compare at call sites. */
    public function wantsHuman(string $message): bool
    {
        return $this->classify($message) === CustomerIntent::HumanHandoffRequest;
    }
}
