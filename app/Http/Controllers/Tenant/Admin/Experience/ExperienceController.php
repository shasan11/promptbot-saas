<?php
namespace App\Http\Controllers\Tenant\Admin\Experience;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
class ExperienceController extends Controller
{
 private function access(Request $r,string $permission='experience.view'):void{abort_unless($r->user('tenant')->can($permission),403);}
    public function index(Request $request): Response
    {
        $this->access($request);
        $csat = DB::table('csat_responses');

        return Inertia::render('Tenant/Admin/Experience/Index', [
            'segments' => DB::table('contact_segments')->latest()->get(['public_uuid', 'name', 'description', 'active', 'cached_count']),
            'lists' => DB::table('contact_lists')->latest()->get(['public_uuid', 'name', 'description', 'active']),
            'forms' => DB::table('support_forms')->select(['public_uuid', 'slug', 'name', 'description', 'active'])
                ->selectSub(DB::table('support_form_submissions')->selectRaw('COUNT(*)')->whereColumn('support_form_id', 'support_forms.id'), 'submissions_count')
                ->latest()->get(),
            'submissions' => DB::table('support_form_submissions')->latest('submitted_at')->limit(50)->get(['public_uuid', 'status', 'submitted_at']),
            'segmentRuleOptions' => $request->user('tenant')->can('experience.manage') ? SegmentController::ruleOptions() : [],
            'helpCenter' => DB::table('help_center_settings')->first(),
            'surveys' => DB::table('csat_surveys')->latest()->get(['public_uuid', 'name', 'question', 'scale', 'active']),
            'csat' => ['average' => (float) ($csat->avg('rating') ?? 0), 'responses' => $csat->count()],
        ]);
    }
 public function updateHelpCenter(Request $r):RedirectResponse{$this->access($r,'experience.manage');$d=$r->validate(['name'=>['required','string','max:255'],'slug'=>['required','alpha_dash','max:100'],'welcome_text'=>['nullable','string','max:2000'],'primary_color'=>['required','regex:/^#[0-9a-fA-F]{6}$/'],'active'=>['required','boolean'],'allow_ticket_submission'=>['required','boolean'],'allow_portal'=>['required','boolean']]);DB::table('help_center_settings')->updateOrInsert(['id'=>1],array_merge($d,['updated_at'=>now(),'created_at'=>now()]));return back()->with('status','Help center settings saved.');}
 public function portalLink(Request $r):RedirectResponse{$this->access($r,'experience.manage');$d=$r->validate(['contact_id'=>['required','exists:contacts,id']]);$plain=Str::random(64);DB::table('customer_portal_tokens')->where('contact_id',$d['contact_id'])->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);DB::table('customer_portal_tokens')->insert(['public_uuid'=>(string)Str::uuid(),'contact_id'=>$d['contact_id'],'token_hash'=>hash('sha256',$plain),'expires_at'=>now()->addDays(7),'created_at'=>now(),'updated_at'=>now()]);return back()->with('portal_url',route('tenant.portal',$plain))->with('status','A seven-day customer portal link was generated.');}
}
