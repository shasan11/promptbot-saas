<?php
namespace App\Http\Controllers\Tenant;
use App\Http\Controllers\Controller;
use App\Services\Developer\OutboundWebhookService;
use App\Services\Experience\CsatService;
use App\Services\Experience\SupportFormService;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
class PublicSupportController extends Controller
{
 public function help(Request $r):Response{$settings=DB::table('help_center_settings')->where('active',true)->first();abort_unless($settings,404);$q=trim((string)$r->query('q'));$articles=DB::table('knowledge_faqs')->where('status','published')->whereNull('deleted_at')->when($q,fn($x)=>$x->where(fn($x)=>$x->where('question','like',"%{$q}%")->orWhere('answer','like',"%{$q}%")))->orderByDesc('priority')->paginate(20);return Inertia::render('Tenant/Public/HelpCenter',['settings'=>$settings,'articles'=>$articles,'query'=>$q,'forms'=>DB::table('support_forms')->where('active',true)->get(['slug','name'])]);}
    public function form(string $slug, SupportFormService $forms): Response
    {
        $form = DB::table('support_forms')->where('slug', $slug)->where('active', true)->first();
        abort_unless($form, 404);

        return Inertia::render('Tenant/Public/SupportForm', [
            'form' => ['slug' => $form->slug, 'name' => $form->name, 'description' => $form->description],
            'fields' => $forms->fields($form->id)->map(fn ($field) => Arr::except((array) $field, ['mapping'])),
        ]);
    }

    public function submit(Request $request, string $slug, SupportFormService $forms): RedirectResponse
    {
        $status = $forms->submit($request, $slug);

        return redirect()->route('tenant.forms.show', $slug)->with('status', $status);
    }
    public function showCsat(Request $request, string $survey, string $resourceType, string $resourceId, CsatService $csat): Response
    {
        $record = $this->survey($survey, $resourceType);
        $resource = $csat->resource($resourceType, $resourceId);
        abort_unless($resource, 404);

        return Inertia::render('Tenant/Public/Csat', [
            'question' => $record->question,
            'scale' => (int) $record->scale,
            'answered' => $this->answered($resourceType, $resource->id),
            'submitUrl' => $request->getRequestUri(),
        ]);
    }

    public function csat(Request $request, string $survey, string $resourceType, string $resourceId, CsatService $csat): RedirectResponse
    {
        $status = DB::transaction(function () use ($request, $survey, $resourceType, $resourceId, $csat): string {
            $record = $this->survey($survey, $resourceType);
            $resource = $csat->resource($resourceType, $resourceId, lock: true);
            abort_unless($resource, 404);
            if ($this->answered($resourceType, $resource->id, lock: true)) {
                return "Thanks, you've already answered";
            }

            $data = $request->validate([
                'rating' => ['required', 'integer', 'min:1', 'max:'.$record->scale],
                'comment' => ['nullable', 'string', 'max:5000'],
            ]);
            $response = (string) Str::uuid();
            DB::table('csat_responses')->insert([
                'public_uuid' => $response, 'csat_survey_id' => $record->id,
                'resource_type' => $resourceType, 'resource_id' => $resource->id,
                'contact_id' => $resource->contact_id, 'scale' => $record->scale,
                'rating' => $data['rating'], 'comment' => $data['comment'] ?? null,
                'response_token_hash' => hash('sha256', $resourceType.':'.$resource->public_uuid),
                'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            app(OutboundWebhookService::class)->record('csat.received', $resource, [
                'survey' => $record->public_uuid, 'rating' => (int) $data['rating'],
                'scale' => (int) $record->scale, 'comment' => $data['comment'] ?? null,
            ]);
            app(TenantAuditLogService::class)->record('csat.received', description: 'Customer satisfaction response received.', subjectType: 'csat_response', subjectLabel: $response);

            return 'Thank you for your feedback.';
        });

        return redirect($request->getRequestUri())->with('status', $status);
    }

    private function survey(string $uuid, string $type): object
    {
        $survey = DB::table('csat_surveys')->where('public_uuid', $uuid)
            ->where('resource_type', $type)->where('active', true)->first();
        abort_unless($survey, 404);

        return $survey;
    }

    private function answered(string $type, int $id, bool $lock = false): bool
    {
        $query = DB::table('csat_responses')->where('resource_type', $type)->where('resource_id', $id);

        return $lock ? $query->lockForUpdate()->first(['id']) !== null : $query->exists();
    }
 public function portal(string $token):Response{$record=DB::table('customer_portal_tokens')->where('token_hash',hash('sha256',$token))->whereNull('revoked_at')->where('expires_at','>',now())->first();abort_unless($record,404);DB::table('customer_portal_tokens')->where('id',$record->id)->update(['last_used_at'=>now(),'updated_at'=>now()]);$contact=DB::table('contacts')->where('id',$record->contact_id)->first();return Inertia::render('Tenant/Public/Portal',['contact'=>$contact,'tickets'=>DB::table('tickets')->join('ticket_statuses','ticket_statuses.id','=','tickets.status_id')->where('tickets.contact_id',$record->contact_id)->select('tickets.public_uuid','tickets.ticket_number','tickets.subject','tickets.priority','ticket_statuses.name as status','tickets.created_at','tickets.updated_at')->latest('tickets.updated_at')->get(),'conversations'=>DB::table('conversations')->where('contact_id',$record->contact_id)->select('public_uuid','subject','status','priority','last_message_at')->latest('last_message_at')->get()]);}
}
