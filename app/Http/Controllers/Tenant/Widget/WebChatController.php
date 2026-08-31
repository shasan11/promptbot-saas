<?php

namespace App\Http\Controllers\Tenant\Widget;

use App\Http\Controllers\Controller;
use App\Models\Channel\WebChatWidget;
use App\Models\Customer\Contact;
use App\Models\Inbox\Conversation;
use App\Models\Inbox\ConversationRating;
use App\Models\Inbox\WebChatVisitor;
use App\Services\Inbox\ConversationService;
use App\Services\Operations\BusinessAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WebChatController extends Controller
{
    // Revalidate-on-every-load rather than a flat max-age: an hour-long cache
    // with no ETag/Last-Modified check is exactly what let a fixed bug's old,
    // broken copy keep running in already-open visitor tabs. Conditional
    // GETs from Symfony's file response still avoid re-transferring the body
    // when nothing changed, so this costs a 304 round trip, not a full refetch.
    public function script(Request $request): BinaryFileResponse
    {
        $response = response()->file(public_path('promptbot-widget.js'), ['Content-Type' => 'application/javascript; charset=UTF-8', 'Cache-Control' => 'no-cache, must-revalidate']);
        $response->isNotModified($request);

        return $response;
    }

    public function config(Request $request, string $key, BusinessAvailabilityService $availability): JsonResponse
    {
        $widget = $this->widget($request, $key);
        $widget->loadMissing('channel.businessHours.intervals');

        // `offline_message` has been a stored, admin-editable, API-returned
        // setting that nothing ever evaluated — the widget had no way to know
        // whether the workspace was open. Resolving it here (rather than in
        // the widget) keeps the business-hours policy server-side, where it
        // cannot be spoofed by editing client state.
        $policy = $widget->channel?->businessHours;
        $online = $availability->isOpen($policy);
        $opensAt = $online ? null : $availability->nextOpensAt($policy);

        return $this->cors($request, response()->json(['name'=>$widget->widget_name,'primaryColor'=>$widget->primary_color,'position'=>$widget->launcher_position,'welcomeMessage'=>$widget->welcome_message,'offlineMessage'=>$widget->offline_message,'requireName'=>$widget->require_name,'requireEmail'=>$widget->require_email,'allowAttachments'=>$widget->allow_attachments,'privacyUrl'=>$widget->privacy_url,'termsUrl'=>$widget->terms_url,
            'online'=>$online,
            'opensAt'=>$opensAt?->toIso8601String(),
            // Deflection: the affordance most likely to stop a question being
            // asked at all, by answering it before the visitor types.
            'suggestedQuestions'=>array_values(array_filter((array) ($widget->suggested_questions ?? []))),
            // Drives whether the widget shows a live-chat affordance or an
            // "leave a message" one; AI can still answer out of hours.
            'aiEnabled'=>(bool) $widget->ai_auto_reply_enabled,
        ]));
    }

    public function session(Request $request, string $key): JsonResponse
    {
        $widget=$this->widget($request,$key); $data=$request->validate(['name'=>[$widget->require_name?'required':'nullable','string','max:255'],'email'=>[$widget->require_email?'required':'nullable','email:rfc','max:255'],'locale'=>['nullable','string','max:12']]);
        $contact=!empty($data['email'])?Contact::firstOrCreate(['email'=>Str::lower($data['email'])],['display_name'=>$data['name']??$data['email'],'first_name'=>$data['name']??null,'status'=>'active','source'=>'web_chat']):Contact::create(['display_name'=>$data['name']??'Website visitor','status'=>'active','source'=>'web_chat']);
        $token=Str::random(64); WebChatVisitor::create(['web_chat_widget_id'=>$widget->id,'contact_id'=>$contact->id,'session_token_hash'=>hash('sha256',$token),'locale'=>$data['locale']??null,'ip_hash'=>hash_hmac('sha256',(string)$request->ip(),config('app.key')),'expires_at'=>now()->addDays(30),'last_seen_at'=>now()]);
        return $this->cors($request,response()->json(['token'=>$token,'visitor'=>$contact->public_uuid],201));
    }

    /**
     * Records a satisfaction rating from the visitor.
     *
     * Scoped to the rater's own conversation via their session token — the
     * conversation is resolved from the visitor, never accepted from the
     * request, so a visitor cannot rate (or overwrite the rating on) somebody
     * else's thread by guessing an id.
     */
    public function rate(Request $request, string $key): JsonResponse
    {
        $widget = $this->widget($request, $key);
        $visitor = $this->visitor($request, $widget);
        $data = $request->validate([
            'score' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        // The session's own bound conversation only — never "the contact's
        // latest conversation". A contact can be shared (the same email can
        // legitimately reopen a session), but that never grants access to a
        // conversation this session did not itself create.
        if (! $visitor->conversation_id) {
            return $this->cors($request, response()->json(['message' => 'No conversation to rate.'], 404));
        }

        ConversationRating::updateOrCreate(
            ['conversation_id' => $visitor->conversation_id],
            ['contact_id' => $visitor->contact_id, 'score' => $data['score'], 'comment' => $data['comment'] ?? null, 'rated_at' => now()],
        );

        return $this->cors($request, response()->json(['message' => 'Thanks for the feedback.'], 201));
    }

    public function messages(Request $request, string $key, ConversationService $service): JsonResponse
    {
        $widget=$this->widget($request,$key); $visitor=$this->visitor($request,$widget); $data=$request->validate(['body'=>['required','string','max:10000'],'client_id'=>['required','string','max:120']]);
        // No AI call here any more. Generation used to run inline in this
        // request, holding a worker for seconds. `receive()` fires
        // ConversationReceived, and QueueConversationAnalysis dispatches the
        // reply job for every channel — dispatching again here would answer
        // the same message twice.
        //
        // `thread_reference` pins this to a conversation unique to this
        // session's own uuid, never to "the contact's most recent open
        // conversation". Two sessions created against the same contact (the
        // same email used twice) therefore always land in two different
        // conversations — sharing a contact for CRM purposes must never imply
        // sharing conversation history or write access.
        $message=$service->receive($widget->channel,$visitor->contact,['body'=>$data['body'],'external_id'=>'widget:'.$data['client_id'],'message_type'=>'text','thread_reference'=>'webchat-session:'.$visitor->public_uuid]);
        if (! $visitor->conversation_id) {
            $visitor->conversation_id = $message->conversation_id;
        }
        $visitor->last_seen_at=now(); $visitor->save();
        // 'id' must stay the numeric DB id, matching poll()'s shape: the widget
        // tracks the highest id it has rendered to ask for only newer messages
        // next time. Sending public_uuid here previously made that Math.max()
        // computation NaN, which silently disabled the poll filter and made
        // every subsequent poll re-send (and re-render) the full history.
        return $this->cors($request,response()->json(['message'=>['id'=>$message->id,'uuid'=>$message->public_uuid,'body'=>$message->body,'direction'=>$message->direction,'sentAt'=>$message->sent_at]],201));
    }

    public function poll(Request $request, string $key): JsonResponse
    {
        $widget=$this->widget($request,$key); $visitor=$this->visitor($request,$widget);
        // The session's own bound conversation only — see messages()/rate()
        // for why a contact match must never substitute for this.
        $conversation=$visitor->conversation_id?Conversation::query()->where('channel_id',$widget->channel_id)->where('id',$visitor->conversation_id)->first():null;
        // Always apply the id filter, never conditionally: when() skipped it
        // whenever $after was falsy (0, or an unparseable value cast to 0 by
        // ->integer()), which is exactly what let a malformed `after` value
        // silently turn every poll into "return the entire history."
        $after=max(0,$request->integer('after'));
        $messages=$conversation?->messages()->where('direction','!=','internal')->where('id','>',$after)->orderBy('id')->limit(100)->get(['id','public_uuid','body','direction','status','sent_at','metadata'])??collect();

        return $this->cors($request,response()->json(['messages'=>$messages->map(fn ($message) => [
            'id' => $message->id, 'uuid' => $message->public_uuid, 'body' => $message->body,
            'direction' => $message->direction, 'status' => $message->status, 'sent_at' => $message->sent_at,
            // Only the display-safe source list is exposed. `metadata` also
            // holds run uuids, retrieval log ids, provider/model names and the
            // resolved behaviour profile — internal detail that must not reach
            // a third-party page, so the column is deliberately not serialised
            // wholesale even though it is now selected.
            'metadata' => ['sources_used' => array_values(array_filter(
                (array) ($message->metadata['sources_used'] ?? []),
                fn ($source) => is_array($source) && filled($source['label'] ?? null),
            ))],
        ])->values()]));
    }

    private function widget(Request $request,string $key): WebChatWidget
    {
        $widget=WebChatWidget::query()->with('channel')->where('public_key',$key)->where('active',true)->whereHas('channel',fn($q)=>$q->where('status','active'))->firstOrFail(); $origin=$request->headers->get('Origin');
        if ($origin && ($widget->allowed_origins??[])!==[] && !in_array(rtrim($origin,'/'),array_map(fn($x)=>rtrim($x,'/'),$widget->allowed_origins),true)) abort(403,'Origin is not allowed.'); return $widget;
    }
    private function visitor(Request $request,WebChatWidget $widget): WebChatVisitor
    {
        $token=$request->bearerToken(); abort_unless($token,401); return WebChatVisitor::query()->with('contact')->where('web_chat_widget_id',$widget->id)->where('session_token_hash',hash('sha256',$token))->where('expires_at','>',now())->firstOrFail();
    }
    private function cors(Request $request,JsonResponse $response): JsonResponse
    {
        if($origin=$request->headers->get('Origin'))$response->headers->set('Access-Control-Allow-Origin',$origin); $response->headers->set('Vary','Origin'); return $response;
    }
}
