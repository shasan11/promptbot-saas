<?php

namespace App\Http\Controllers\Tenant\Admin\Channel;

use App\Enums\AI\KnowledgePolicy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Channel\BotProfileRequest;
use App\Models\Channel\BotProfile;
use App\Models\Team;
use App\Services\AI\Response\BehaviorPreviewService;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * CRUD for bot behaviour profiles.
 *
 * The table existed with no way to reach it, which meant every workspace ran
 * on `BotProfile::defaults()` whether that suited them or not — the tone,
 * length and escalation thresholds were configurable in the schema and
 * hardcoded in practice.
 */
class BotProfileController extends Controller
{
    public function __construct(private readonly TenantAuditLogService $audit) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', BotProfile::class);

        return Inertia::render('Tenant/Admin/BotProfiles/Index', [
            'profiles' => BotProfile::query()
                ->with('escalationTeam:id,name')
                // The channel count is the answer to "is this profile
                // actually doing anything?", which is the first thing anyone
                // asks when looking at a list of them.
                ->withCount('channels')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->paginate(20),
            'defaults' => $this->defaultsPayload(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', BotProfile::class);

        return Inertia::render('Tenant/Admin/BotProfiles/Form', array_merge($this->formData(), ['profile' => null]));
    }

    public function store(BotProfileRequest $request): RedirectResponse
    {
        Gate::authorize('create', BotProfile::class);

        $profile = DB::transaction(fn () => $this->persist($request, new BotProfile(['created_by' => $request->user('tenant')->id])));

        $this->audit->record('bot_profile.created', description: "Created bot profile \"{$profile->name}\"", subject: $profile);

        return redirect()->route('tenant.admin.bot-profiles.index')->with('status', 'Bot profile created.');
    }

    public function edit(BotProfile $botProfile): Response
    {
        Gate::authorize('update', $botProfile);

        return Inertia::render('Tenant/Admin/BotProfiles/Form', array_merge($this->formData(), [
            'profile' => $botProfile->loadCount('channels'),
        ]));
    }

    public function update(BotProfileRequest $request, BotProfile $botProfile): RedirectResponse
    {
        Gate::authorize('update', $botProfile);

        $before = $botProfile->only(array_keys($request->validated()));
        DB::transaction(fn () => $this->persist($request, $botProfile));

        $this->audit->record(
            'bot_profile.updated',
            description: "Updated bot profile \"{$botProfile->name}\"",
            subject: $botProfile,
            oldValues: $before,
            newValues: $request->validated(),
        );

        return redirect()->route('tenant.admin.bot-profiles.index')->with('status', 'Bot profile updated.');
    }

    public function destroy(BotProfile $botProfile): RedirectResponse
    {
        Gate::authorize('delete', $botProfile);

        // The foreign key is nullOnDelete, so attached channels fall back to
        // the documented defaults rather than breaking — but silently changing
        // several channels' behaviour is not something to do without saying so.
        $attached = $botProfile->channels()->count();
        $name = $botProfile->name;
        $botProfile->delete();

        $this->audit->record('bot_profile.deleted', description: "Deleted bot profile \"{$name}\"", subject: null, subjectLabel: $name, metadata: ['channels_detached' => $attached]);

        return redirect()->route('tenant.admin.bot-profiles.index')->with(
            'status',
            $attached > 0
                ? "Bot profile removed. {$attached} channel(s) reverted to the default behaviour."
                : 'Bot profile removed.',
        );
    }

    private function persist(BotProfileRequest $request, BotProfile $profile): BotProfile
    {
        $data = $request->validated();
        $profile->fill($data)->save();

        // Exactly one default, enforced here rather than by a unique index:
        // MySQL would treat every `false` as a distinct value and a partial
        // index is not available, so the constraint has to live in the write
        // path that owns it.
        if ($profile->is_default) {
            BotProfile::query()->whereKeyNot($profile->id)->where('is_default', true)->update(['is_default' => false]);
        }

        return $profile;
    }

    /**
     * Generates a reply with the *saved* profile so an admin can hear how
     * their bot sounds before a customer does.
     *
     * Runs the real runtime rather than a mock — see `BehaviorPreviewService`
     * for why. Because it costs a provider call, it is rate limited per user
     * and gated on the same `channels.update` permission as editing the
     * profile: previewing is part of configuring, not a separate capability.
     */
    public function preview(Request $request, BotProfile $botProfile, BehaviorPreviewService $preview): JsonResponse
    {
        Gate::authorize('update', $botProfile);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $key = 'bot-profile-preview:'.$request->user('tenant')->id;

        if (RateLimiter::tooManyAttempts($key, (int) config('ai.rate_limits.playground_per_minute', 15))) {
            return response()->json([
                'message' => 'Too many previews. Try again in a moment.',
            ], 429);
        }

        RateLimiter::hit($key, 60);

        return response()->json([
            'result' => $preview->preview($botProfile, $data['message'], $request->user('tenant')),
        ]);
    }

    private function formData(): array
    {
        return [
            'teams' => Team::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'defaults' => $this->defaultsPayload(),
            // The option lists are served from the model's constants rather
            // than duplicated in the JSX, so adding a tone is a one-line change
            // that cannot leave the form and the validator disagreeing.
            'options' => [
                'tones' => BotProfile::TONES,
                'response_lengths' => BotProfile::RESPONSE_LENGTHS,
                'formatting_modes' => BotProfile::FORMATTING_MODES,
                'emoji_policies' => BotProfile::EMOJI_POLICIES,
                'language_policies' => BotProfile::LANGUAGE_POLICIES,
                'greeting_styles' => BotProfile::GREETING_STYLES,
                'knowledge_policies' => KnowledgePolicy::values(),
                'citation_displays' => BotProfile::CITATION_DISPLAYS,
                'clarification_policies' => BotProfile::CLARIFICATION_POLICIES,
                'handoff_styles' => BotProfile::HANDOFF_STYLES,
                'sales_behaviors' => BotProfile::SALES_BEHAVIORS,
                'max_examples' => BotProfile::MAX_EXAMPLES,
                'max_example_length' => BotProfile::MAX_EXAMPLE_LENGTH,
                'max_terms' => BotProfile::MAX_TERMS,
                'preview_presets' => BehaviorPreviewService::PRESETS,
            ],
        ];
    }

    /**
     * The behaviour a channel gets with no profile attached — shown in the UI
     * so "no profile" is a visible, understood configuration rather than a
     * blank.
     */
    private function defaultsPayload(): array
    {
        // Returned straight from the model's own defaults, so a field added to
        // the schema cannot be forgotten here and arrive at the form as
        // undefined — which React would render as an uncontrolled input.
        return BotProfile::defaultAttributes();
    }
}
