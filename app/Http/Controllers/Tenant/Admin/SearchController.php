<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Knowledge\KnowledgeFaq;
use App\Models\Ticket\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SearchController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($request->user('tenant')->can('customers.view') || $request->user('tenant')->can('inbox.view'), 403);

        $query = trim((string) $request->query('q'));
        abort_if(mb_strlen($query) > 255, 422);

        return Inertia::render('Tenant/Admin/Search/Index', [
            'query' => $query,
            'contacts' => $query ? $this->searchContacts($query) : [],
            'conversations' => $query ? $this->searchConversations($query) : [],
            'tickets' => $query ? $this->searchTickets($query) : [],
            'articles' => $query ? $this->searchArticles($query) : [],
        ]);
    }

    private function searchContacts(string $query)
    {
        $like = $this->likeTerm($query);

        return Contact::query()
            ->where(fn (Builder $q) => $q
                ->where('display_name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like))
            ->limit(20)
            ->get(['public_uuid', 'display_name', 'email']);
    }

    /**
     * Subject alone used to be the only thing this matched against, which
     * meant most conversations were unreachable by search: chat-originated
     * threads rarely have a subject at all. This now also matches the
     * contact the conversation belongs to (by far the most natural thing to
     * type) and what was actually said, via full-text on the message body —
     * falling back to a plain LIKE scan if full-text is unavailable (older
     * installs predating the index, or a MySQL-compatible host without it),
     * so search degrades instead of breaking.
     */
    private function searchConversations(string $query)
    {
        $like = $this->likeTerm($query);
        $boolean = $this->booleanFullTextExpression($query);

        $matchesSubjectOrContact = fn (Builder $q) => $q
            ->where('subject', 'like', $like)
            ->orWhereHas('contact', fn (Builder $contact) => $contact
                ->where('display_name', 'like', $like)
                ->orWhere('email', 'like', $like));

        $conversations = Conversation::query()
            ->with(['contact:id,display_name', 'channel:id,name'])
            ->where(function (Builder $q) use ($matchesSubjectOrContact, $boolean) {
                $matchesSubjectOrContact($q);

                if ($boolean !== '') {
                    $q->orWhereHas('messages', fn (Builder $message) => $message
                        ->whereRaw('MATCH(body) AGAINST (? IN BOOLEAN MODE)', [$boolean]));
                }
            })
            ->latest('last_message_at')
            ->limit(20);

        try {
            return $conversations->get(['public_uuid', 'subject', 'status', 'contact_id', 'channel_id']);
        } catch (Throwable) {
            return Conversation::query()
                ->with(['contact:id,display_name', 'channel:id,name'])
                ->where(function (Builder $q) use ($matchesSubjectOrContact, $like) {
                    $matchesSubjectOrContact($q);
                    $q->orWhereHas('messages', fn (Builder $message) => $message->where('body', 'like', $like));
                })
                ->latest('last_message_at')
                ->limit(20)
                ->get(['public_uuid', 'subject', 'status', 'contact_id', 'channel_id']);
        }
    }

    private function searchTickets(string $query)
    {
        $like = $this->likeTerm($query);

        return Ticket::query()
            ->where(fn (Builder $q) => $q
                ->where('subject', 'like', $like)
                ->orWhere('ticket_number', 'like', $like))
            ->limit(20)
            ->get(['public_uuid', 'ticket_number', 'subject']);
    }

    private function searchArticles(string $query)
    {
        return KnowledgeFaq::query()
            ->where('question', 'like', $this->likeTerm($query))
            ->where('status', 'published')
            ->limit(20)
            ->get(['uuid', 'question']);
    }

    private function likeTerm(string $value): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value).'%';
    }

    /**
     * Builds a BOOLEAN MODE full-text expression from free-typed input.
     *
     * Every term is quoted so user input cannot inject full-text operators
     * (`+`, `-`, `*`, wildcards, parentheses), and each is treated as optional
     * rather than required — demanding every word appear would return nothing
     * for most natural search phrases. Terms under MySQL's default 3-character
     * minimum token length are dropped since they can never match.
     */
    private function booleanFullTextExpression(string $query): string
    {
        $cleaned = preg_replace('/[+\-><()~*"@]+/', ' ', $query) ?? '';
        $words = preg_split('/\s+/u', trim($cleaned), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $terms = [];

        foreach ($words as $word) {
            if (mb_strlen($word) < 3) {
                continue;
            }

            $terms[] = '"'.str_replace('"', '', $word).'"';
        }

        return implode(' ', array_slice($terms, 0, 32));
    }
}
