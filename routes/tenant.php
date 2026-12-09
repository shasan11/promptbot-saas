<?php

declare(strict_types=1);

use App\Http\Controllers\LegacyPathRedirectController;
use App\Http\Controllers\Tenant\Admin\Administration\BusinessHourController;
use App\Http\Controllers\Tenant\Admin\Administration\DepartmentController;
use App\Http\Controllers\Tenant\Admin\Administration\HolidayController;
use App\Http\Controllers\Tenant\Admin\Administration\InvitationController;
use App\Http\Controllers\Tenant\Admin\Administration\RoleController;
use App\Http\Controllers\Tenant\Admin\Administration\TeamController;
use App\Http\Controllers\Tenant\Admin\Administration\UserController as AdministrationUserController;
use App\Http\Controllers\Tenant\Admin\Administration\WorkspaceSettingsController;
use App\Http\Controllers\Tenant\Admin\AI\OverviewController as AIOverviewController;
use App\Http\Controllers\Tenant\Admin\AI\AgentController as AIAgentController;
use App\Http\Controllers\Tenant\Admin\AI\PlaygroundController as AIPlaygroundController;
use App\Http\Controllers\Tenant\Admin\AI\PromptController as AIPromptController;
use App\Http\Controllers\Tenant\Admin\AI\ApprovalController as AIApprovalController;
use App\Http\Controllers\Tenant\Admin\AI\OperationsController as AIOperationsController;
use App\Http\Controllers\Tenant\Admin\AI\EvaluationController as AIEvaluationController;
use App\Http\Controllers\Tenant\Admin\AI\InboxCopilotController as AIInboxCopilotController;
use App\Http\Controllers\Tenant\Admin\AI\TicketCopilotController as AITicketCopilotController;
use App\Http\Controllers\Tenant\Admin\AI\ReportInsightController as AIReportInsightController;
use App\Http\Controllers\Tenant\Admin\AI\CustomerBriefController as AICustomerBriefController;
use App\Http\Controllers\Tenant\Admin\AI\ProviderController as AIProviderController;
use App\Http\Controllers\Tenant\Admin\AI\SettingsController as AISettingsController;
use App\Http\Controllers\Tenant\Admin\Automation\AutomationController;
use App\Http\Controllers\Tenant\Admin\Automation\AutomationRuleController;
use App\Http\Controllers\Tenant\Admin\Channel\BotProfileController;
use App\Http\Controllers\Tenant\Admin\Channel\ChannelController;
use App\Http\Controllers\Tenant\Admin\Connections\ApiOperationController;
use App\Http\Controllers\Tenant\Admin\Connections\ConnectionController;
use App\Http\Controllers\Tenant\Admin\Connections\CredentialController;
use App\Http\Controllers\Tenant\Admin\Connections\DatabaseConfigController;
use App\Http\Controllers\Tenant\Admin\Connections\DataSourceController;
use App\Http\Controllers\Tenant\Admin\Connections\IntegrationCatalogController;
use App\Http\Controllers\Tenant\Admin\Connections\McpToolController;
use App\Http\Controllers\Tenant\Admin\Connections\OAuthAuthorizationController;
use App\Http\Controllers\Tenant\Admin\Connections\OperationsController;
use App\Http\Controllers\Tenant\Admin\Connections\PermissionController;
use App\Http\Controllers\Tenant\Admin\Connections\SyncRunController;
use App\Http\Controllers\Tenant\Admin\Connections\WebhookEventController;
use App\Http\Controllers\Tenant\Admin\Customer\CompanyController;
use App\Http\Controllers\Tenant\Admin\Customer\ContactController;
use App\Http\Controllers\Tenant\Admin\Customer\CustomerOverviewController;
use App\Http\Controllers\Tenant\Admin\Customer\CustomerImportController;
use App\Http\Controllers\Tenant\Admin\Customer\CustomFieldController;
use App\Http\Controllers\Tenant\Admin\Customer\TagController;
use App\Http\Controllers\Tenant\Admin\DashboardController as TenantAdminDashboardController;
use App\Http\Controllers\Tenant\Admin\Inbox\InboxSetupController;
use App\Http\Controllers\Tenant\Admin\WorkspaceEntryController;
use App\Http\Controllers\Tenant\Admin\SettingsController;
use App\Http\Controllers\Tenant\Admin\Experience\ExperienceController;
use App\Http\Controllers\Tenant\Admin\Experience\ContactListController;
use App\Http\Controllers\Tenant\Admin\Experience\SegmentController;
use App\Http\Controllers\Tenant\Admin\Experience\SurveyController;
use App\Http\Controllers\Tenant\Admin\Experience\SupportFormController;
use App\Http\Controllers\Tenant\Admin\Governance\GovernanceController;
use App\Http\Controllers\Tenant\Admin\Governance\WebhookController;
use App\Http\Controllers\Tenant\Admin\Inbox\AttachmentController;
use App\Http\Controllers\Tenant\Admin\Inbox\ConversationController;
use App\Http\Controllers\Tenant\Admin\Knowledge\CollectionController as KnowledgeCollectionController;
use App\Http\Controllers\Tenant\Admin\Knowledge\DocumentController as KnowledgeDocumentController;
use App\Http\Controllers\Tenant\Admin\Knowledge\ArticleController as KnowledgeArticleController;
use App\Http\Controllers\Tenant\Admin\Knowledge\FaqController as KnowledgeFaqController;
use App\Http\Controllers\Tenant\Admin\Knowledge\KnowledgeBaseController;
use App\Http\Controllers\Tenant\Admin\Knowledge\KnowledgeSettingsController;
use App\Http\Controllers\Tenant\Admin\Knowledge\ManualTextController as KnowledgeManualTextController;
use App\Http\Controllers\Tenant\Admin\Knowledge\OperationsController as KnowledgeOperationsController;
use App\Http\Controllers\Tenant\Admin\Knowledge\OverviewController as KnowledgeOverviewController;
use App\Http\Controllers\Tenant\Admin\Knowledge\PlaygroundController as KnowledgePlaygroundController;
use App\Http\Controllers\Tenant\Admin\Knowledge\SourceController as KnowledgeSourceController;
use App\Http\Controllers\Tenant\Admin\Knowledge\WebsiteController as KnowledgeWebsiteController;
use App\Http\Controllers\Tenant\Admin\NotificationController;
use App\Http\Controllers\Tenant\Admin\Operations\OperationsController as SupportOperationsController;
use App\Http\Controllers\Tenant\Admin\Operations\AssignmentRuleController;
use App\Http\Controllers\Tenant\Admin\Operations\EscalationController;
use App\Http\Controllers\Tenant\Admin\Operations\QueueController;
use App\Http\Controllers\Tenant\Admin\Operations\SlaPolicyController;
use App\Http\Controllers\Tenant\Admin\ProfileController;
use App\Http\Controllers\Tenant\Admin\Quality\QualityWorkforceController;
use App\Http\Controllers\Tenant\Admin\Quality\ReviewController;
use App\Http\Controllers\Tenant\Admin\Quality\CoachingController;
use App\Http\Controllers\Tenant\Admin\Workforce\ShiftController;
use App\Http\Controllers\Tenant\Admin\Workforce\TimeOffController;
use App\Http\Controllers\Tenant\Admin\Quality\ScorecardController;
use App\Http\Controllers\Tenant\Admin\Reporting\BotPerformanceController;
use App\Http\Controllers\Tenant\Admin\Reporting\ReportingController;
use App\Http\Controllers\Tenant\Admin\Reporting\SavedReportController;
use App\Http\Controllers\Tenant\Admin\SearchController;
use App\Http\Controllers\Tenant\Admin\Task\TaskController;
use App\Http\Controllers\Tenant\Admin\Ticket\TicketController;
use App\Http\Controllers\Tenant\Admin\Ticket\TicketSettingsController;
use App\Http\Controllers\Tenant\Auth\TenantAuthenticatedSessionController;
use App\Http\Controllers\Tenant\Auth\TenantNewPasswordController;
use App\Http\Controllers\Tenant\Auth\TenantPasswordResetLinkController;
use App\Http\Controllers\Tenant\Channel\InboundEmailController;
use App\Http\Controllers\Tenant\Channel\InboundInstagramController;
use App\Http\Controllers\Tenant\Channel\InboundMessengerController;
use App\Http\Controllers\Tenant\Channel\InboundSmsController;
use App\Http\Controllers\Tenant\Channel\InboundTelegramController;
use App\Http\Controllers\Tenant\Channel\InboundWhatsappController;
use App\Http\Controllers\Tenant\Connections\InboundWebhookController;
use App\Http\Controllers\Tenant\InvitationAcceptController;
use App\Http\Controllers\Tenant\PublicSupportController;
use App\Http\Controllers\Tenant\Widget\WebChatController;
use App\Http\Controllers\Tenant\Widget\WidgetCorsController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
*/

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    'tenant.active',
])->group(function () {
    Route::middleware('guest:tenant')->group(function (): void {
        Route::redirect('/tenant/login', '/login');
        Route::get('/login', [TenantAuthenticatedSessionController::class, 'create'])->name('tenant.login');
        Route::post('/login', [TenantAuthenticatedSessionController::class, 'store']);

        // Password recovery for workspace staff. Customers had a full reset
        // flow through the portal guard and staff had none, so a locked-out
        // agent could only be restored by another administrator.
        Route::get('/forgot-password', [TenantPasswordResetLinkController::class, 'create'])->name('tenant.password.request');
        Route::post('/forgot-password', [TenantPasswordResetLinkController::class, 'store'])
            // Rate limited on top of the broker's own throttle: the broker
            // throttles per address, this throttles per client, which is what
            // stops the endpoint being used to enumerate accounts.
            ->middleware('throttle:6,1')
            ->name('tenant.password.email');
        Route::get('/reset-password/{token}', [TenantNewPasswordController::class, 'create'])->name('tenant.password.reset');
        Route::post('/reset-password', [TenantNewPasswordController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('tenant.password.store');

        Route::get('/invitation/{token}', [InvitationAcceptController::class, 'show'])->name('tenant.invitation.show');
        Route::post('/invitation/{token}/accept', [InvitationAcceptController::class, 'accept'])->name('tenant.invitation.accept');
    });

    Route::post('/tenant/logout', [TenantAuthenticatedSessionController::class, 'destroy'])
        ->middleware('auth:tenant')
        ->name('tenant.logout');

    Route::post('/webhooks/inbound/{endpointPath}', InboundWebhookController::class)
        ->where('endpointPath', '.*')
        ->name('tenant.webhooks.inbound');

    Route::get('/widget/promptbot.js', [WebChatController::class, 'script'])->name('tenant.widget.script');
    Route::get('/widget/api/{key}/config', [WebChatController::class, 'config'])->middleware('throttle:120,1,widget-config')->name('tenant.widget.config');
    Route::post('/widget/api/{key}/session', [WebChatController::class, 'session'])->middleware('throttle:20,1,widget-session')->name('tenant.widget.session');
    Route::get('/widget/api/{key}/messages', [WebChatController::class, 'poll'])->middleware('throttle:120,1,widget-poll')->name('tenant.widget.messages.poll');
    Route::post('/widget/api/{key}/messages', [WebChatController::class, 'messages'])->middleware('throttle:60,1,widget-send')->name('tenant.widget.messages.store');
    Route::post('/widget/api/{key}/rate', [WebChatController::class, 'rate'])->middleware('throttle:10,1,widget-rate')->name('tenant.widget.rate');
    Route::options('/widget/api/{key}/{path?}', WidgetCorsController::class)->where('path', '.*');
    Route::post('/channels/email/{channel}/inbound', InboundEmailController::class)->middleware('throttle:120,1,inbound-email')->name('tenant.channels.email.inbound');
    // GET+POST on one route: Meta calls the same URL for both the webhook
    // verification handshake and event delivery.
    Route::match(['get', 'post'], '/channels/whatsapp/{channel}/webhook', InboundWhatsappController::class)->middleware('throttle:120,1,inbound-whatsapp')->name('tenant.channels.whatsapp.webhook');
    Route::match(['get', 'post'], '/channels/messenger/{channel}/webhook', InboundMessengerController::class)->middleware('throttle:120,1,inbound-messenger')->name('tenant.channels.messenger.webhook');
    Route::match(['get', 'post'], '/channels/instagram/{channel}/webhook', InboundInstagramController::class)->middleware('throttle:120,1,inbound-instagram')->name('tenant.channels.instagram.webhook');
    Route::post('/channels/telegram/{channel}/webhook', InboundTelegramController::class)->middleware('throttle:120,1,inbound-telegram')->name('tenant.channels.telegram.webhook');
    Route::post('/channels/sms/{channel}/webhook', InboundSmsController::class)->middleware('throttle:120,1,inbound-sms')->name('tenant.channels.sms.webhook');
    Route::get('/help', [PublicSupportController::class, 'help'])->middleware('throttle:120,1,public-help')->name('tenant.help');
    Route::get('/forms/{slug}', [PublicSupportController::class, 'form'])->middleware('throttle:120,1,public-form-view')->name('tenant.forms.show');
    Route::post('/forms/{slug}', [PublicSupportController::class, 'submit'])->middleware('throttle:10,1,public-form-submit')->name('tenant.forms.submit');
    Route::get('/csat/{survey}/{resourceType}/{resourceId}', [PublicSupportController::class, 'showCsat'])->middleware(['signed', 'throttle:120,1,public-csat-view'])->name('tenant.csat.show');
    Route::post('/csat/{survey}/{resourceType}/{resourceId}', [PublicSupportController::class, 'csat'])->middleware(['signed', 'throttle:10,1,public-csat'])->name('tenant.csat.submit');
    Route::get('/portal/{token}', [PublicSupportController::class, 'portal'])->middleware('throttle:30,1,public-portal')->name('tenant.portal');

    Route::middleware('auth:tenant')->name('tenant.admin.')->group(function (): void {
        Route::get('/dashboard', TenantAdminDashboardController::class)->name('dashboard');
        Route::post('/dashboard/inbox-setup/web-chat', [ChannelController::class, 'storeForInboxSetup'])->middleware('throttle:10,1')->name('inbox-setup.web-chat');
        Route::get('/dashboard/inbox-setup/{channel}/preview', [InboxSetupController::class, 'preview'])->name('inbox-setup.preview');
        Route::post('/dashboard/inbox-setup/{channel}', [InboxSetupController::class, 'confirm'])->middleware('throttle:20,1')->name('inbox-setup.confirm');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
        Route::get('/search', SearchController::class)->name('search');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        // Polled by the open tab to raise desktop notifications, which cannot
        // ride Inertia's shared props because they must appear without a page
        // navigation. Throttled because every open tab hits it on a timer.
        Route::get('/notifications/feed', [NotificationController::class, 'feed'])->middleware('throttle:60,1')->name('notifications.feed');
        Route::put('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::put('/notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
        Route::put('/notification-preferences', [NotificationController::class, 'preference'])->name('notifications.preferences');

        Route::get('/engagement', [WorkspaceEntryController::class, 'engagement'])->name('engagement.entry');
        Route::get('/operations-workspace', [WorkspaceEntryController::class, 'operations'])->name('operations.entry');
        Route::get('/platform', [WorkspaceEntryController::class, 'platform'])->name('platform.entry');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');

        Route::prefix('customers')->name('customers.')->group(function (): void {
            Route::get('/', CustomerOverviewController::class)->name('index');
            Route::post('contacts/bulk', [ContactController::class, 'bulk'])->name('contacts.bulk');
            Route::post('contacts/{contact}/lists', [ContactListController::class, 'contact'])->name('contacts.lists');
            Route::post('contacts/{contact}/restore', [ContactController::class, 'restore'])->name('contacts.restore');
            Route::post('contacts/{contact}/ai-brief', [AICustomerBriefController::class, 'contact'])->middleware(['tenant.feature:ai_platform', 'throttle:10,60'])->name('contacts.ai-brief');
            Route::resource('contacts', ContactController::class);

            Route::post('companies/{company}/restore', [CompanyController::class, 'restore'])->name('companies.restore');
            Route::post('companies/{company}/ai-brief', [AICustomerBriefController::class, 'company'])->middleware(['tenant.feature:ai_platform', 'throttle:10,60'])->name('companies.ai-brief');
            Route::resource('companies', CompanyController::class);

            Route::get('tags', [TagController::class, 'index'])->name('tags.index');
            Route::post('tags', [TagController::class, 'store'])->name('tags.store');
            Route::put('tags/{tag}', [TagController::class, 'update'])->name('tags.update');
            Route::post('tags/{tag}/merge', [TagController::class, 'merge'])->name('tags.merge');

            Route::get('custom-fields', [CustomFieldController::class, 'index'])->name('custom-fields.index');
            Route::post('custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
            Route::put('custom-fields/{customField}', [CustomFieldController::class, 'update'])->name('custom-fields.update');
            Route::delete('custom-fields/{customField}', [CustomFieldController::class, 'destroy'])->name('custom-fields.destroy');

            Route::get('imports', [CustomerImportController::class, 'index'])->name('imports.index');
            Route::post('imports', [CustomerImportController::class, 'store'])->name('imports.store');
            Route::get('exports/contacts', [CustomerImportController::class, 'export'])->name('exports.contacts');
        });

        Route::resource('channels', ChannelController::class);
        Route::post('channels/{channel}/rotate-inbound-secret', [ChannelController::class, 'rotateInboundSecret'])->name('channels.rotate-inbound-secret');

        // No `show`: a bot profile is a settings record, and a read-only page
        // of the same fields the edit form already displays would be a second
        // place to keep in sync for no gain.
        Route::resource('bot-profiles', BotProfileController::class)->except('show');
        // Runs a real generation against the saved profile so an admin can hear
        // the voice they configured. POST because it costs a provider call and
        // must not be replayable from a bookmark or prefetch.
        Route::post('bot-profiles/{botProfile}/preview', [BotProfileController::class, 'preview'])->name('bot-profiles.preview');

        Route::prefix('inbox')->name('inbox.')->group(function (): void {
            Route::get('/', [ConversationController::class, 'index'])->name('index');
            Route::get('{conversation}', [ConversationController::class, 'show'])->name('show');
            Route::post('{conversation}/reply', [ConversationController::class, 'reply'])->name('reply');
            Route::put('{conversation}', [ConversationController::class, 'update'])->name('update');
            Route::post('{conversation}/assign', [ConversationController::class, 'assign'])->name('assign');
            Route::post('{conversation}/follow', [ConversationController::class, 'follow'])->name('follow');
            // Taking over from the AI is implicit — it happens on a teammate's
            // first reply — so handing back has to be explicit, or a
            // conversation stays owned by a human forever and silently stops
            // being auto-answered.
            // Batch triage. Authorisation is re-checked per conversation
            // inside the controller, never once for the whole batch.
            Route::post('bulk', [ConversationController::class, 'bulk'])->name('bulk');
            Route::post('{conversation}/return-to-ai', [ConversationController::class, 'returnToAi'])->name('return-to-ai');
            Route::post('{conversation}/ai', [AIInboxCopilotController::class, 'run'])->middleware(['tenant.feature:ai_platform', 'throttle:20,1'])->name('ai.run');
            Route::post('messages/{message}/attachments', [AttachmentController::class, 'store'])->name('attachments.store');
            Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])->middleware('signed')->name('attachments.download');
        });

        Route::post('tickets/{ticket}/ai', [AITicketCopilotController::class, 'run'])->middleware(['tenant.feature:ai_platform', 'throttle:20,1'])->name('tickets.ai.run');
        Route::post('tickets/{ticket}/comments', [TicketController::class, 'comment'])->name('tickets.comments.store');
        Route::post('tickets/{ticket}/merge', [TicketController::class, 'merge'])->name('tickets.merge');
        Route::get('tickets/settings/configuration', [TicketSettingsController::class, 'index'])->name('tickets.settings.index');
        Route::post('tickets/settings/statuses', [TicketSettingsController::class, 'storeStatus'])->name('tickets.settings.statuses.store');
        Route::put('tickets/settings/statuses/{status}', [TicketSettingsController::class, 'updateStatus'])->name('tickets.settings.statuses.update');
        Route::post('tickets/settings/categories', [TicketSettingsController::class, 'storeCategory'])->name('tickets.settings.categories.store');
        Route::put('tickets/settings/categories/{category}', [TicketSettingsController::class, 'updateCategory'])->name('tickets.settings.categories.update');
        Route::resource('tickets', TicketController::class);
        Route::resource('tasks', TaskController::class);

        Route::get('operations', [SupportOperationsController::class, 'index'])->name('operations.index');
        Route::post('operations/queues', [QueueController::class, 'store'])->name('operations.queues.store');
        Route::put('operations/queues/{queue}', [QueueController::class, 'update'])->name('operations.queues.update');
        Route::put('operations/queues/{queue}/toggle', [QueueController::class, 'toggle'])->name('operations.queues.toggle');
        Route::delete('operations/queues/{queue}', [QueueController::class, 'destroy'])->name('operations.queues.destroy');
        Route::put('operations/queues/{queue}/reassign', [QueueController::class, 'reassign'])->name('operations.queues.reassign');
        Route::put('operations/presence/{user}', [SupportOperationsController::class, 'updatePresence'])->name('operations.presence.update');
        Route::post('operations/rules', [AssignmentRuleController::class, 'store'])->name('operations.rules.store');
        Route::put('operations/rules/{assignmentRule}', [AssignmentRuleController::class, 'update'])->name('operations.rules.update');
        Route::put('operations/rules/{assignmentRule}/toggle', [AssignmentRuleController::class, 'toggle'])->name('operations.rules.toggle');
        Route::delete('operations/rules/{assignmentRule}', [AssignmentRuleController::class, 'destroy'])->name('operations.rules.destroy');
        Route::post('operations/sla', [SlaPolicyController::class, 'store'])->name('operations.sla.store');
        Route::put('operations/sla/{slaPolicy}', [SlaPolicyController::class, 'update'])->name('operations.sla.update');
        Route::put('operations/sla/{slaPolicy}/toggle', [SlaPolicyController::class, 'toggle'])->name('operations.sla.toggle');
        Route::delete('operations/sla/{slaPolicy}', [SlaPolicyController::class, 'destroy'])->name('operations.sla.destroy');
        Route::put('operations/sla/{slaPolicy}/reassign', [SlaPolicyController::class, 'reassign'])->name('operations.sla.reassign');
        Route::post('operations/escalations', [EscalationController::class, 'store'])->name('operations.escalations.store');
        Route::put('operations/escalations/{escalation}', [EscalationController::class, 'update'])->name('operations.escalations.update');
        Route::put('operations/escalations/{escalation}/toggle', [EscalationController::class, 'toggle'])->name('operations.escalations.toggle');
        Route::delete('operations/escalations/{escalation}', [EscalationController::class, 'destroy'])->name('operations.escalations.destroy');

        Route::get('automation', [AutomationController::class, 'index'])->name('automation.index');
        Route::post('automation/saved-replies', [AutomationController::class, 'storeReply'])->name('automation.saved-replies.store');
        Route::delete('automation/saved-replies/{savedReply}', [AutomationController::class, 'destroyReply'])->name('automation.saved-replies.destroy');
        Route::post('automation/macros', [AutomationController::class, 'storeMacro'])->name('automation.macros.store');
        Route::delete('automation/macros/{macro}', [AutomationController::class, 'destroyMacro'])->name('automation.macros.destroy');
        Route::post('automation/rules', [AutomationRuleController::class, 'store'])->name('automation.rules.store');
        Route::put('automation/rules/{automationRule}/toggle', [AutomationRuleController::class, 'toggle'])->name('automation.rules.toggle');
        Route::put('automation/rules/{automationRule}', [AutomationRuleController::class, 'update'])->name('automation.rules.update');
        Route::delete('automation/rules/{automationRule}', [AutomationRuleController::class, 'destroy'])->name('automation.rules.destroy');

        Route::get('experience', [ExperienceController::class, 'index'])->name('experience.index');
        Route::post('experience/segments', [SegmentController::class, 'store'])->name('experience.segments.store');
        Route::get('experience/segments/{segment}', [SegmentController::class, 'show'])->name('experience.segments.show');
        Route::put('experience/segments/{segment}', [SegmentController::class, 'update'])->name('experience.segments.update');
        Route::put('experience/segments/{segment}/toggle', [SegmentController::class, 'toggle'])->name('experience.segments.toggle');
        Route::delete('experience/segments/{segment}', [SegmentController::class, 'destroy'])->name('experience.segments.destroy');
        Route::get('experience/segments/{segment}/export', [SegmentController::class, 'export'])->name('experience.segments.export');
        Route::post('experience/lists', [ContactListController::class, 'store'])->name('experience.lists.store');
        Route::get('experience/lists/{list}', [ContactListController::class, 'show'])->name('experience.lists.show');
        Route::put('experience/lists/{list}', [ContactListController::class, 'update'])->name('experience.lists.update');
        Route::put('experience/lists/{list}/toggle', [ContactListController::class, 'toggle'])->name('experience.lists.toggle');
        Route::delete('experience/lists/{list}', [ContactListController::class, 'destroy'])->name('experience.lists.destroy');
        Route::get('experience/lists/{list}/export', [ContactListController::class, 'export'])->name('experience.lists.export');
        Route::post('experience/lists/{list}/segment', [ContactListController::class, 'addSegment'])->name('experience.lists.segment');
        Route::post('experience/lists/{list}/import', [ContactListController::class, 'import'])->name('experience.lists.import');
        Route::post('experience/forms', [SupportFormController::class, 'store'])->name('experience.forms.store');
        Route::get('experience/forms/{form}/edit', [SupportFormController::class, 'edit'])->name('experience.forms.edit');
        Route::put('experience/forms/{form}', [SupportFormController::class, 'update'])->name('experience.forms.update');
        Route::put('experience/forms/{form}/toggle', [SupportFormController::class, 'toggle'])->name('experience.forms.toggle');
        Route::delete('experience/forms/{form}', [SupportFormController::class, 'destroy'])->name('experience.forms.destroy');
        Route::get('experience/forms/{form}/submissions', [SupportFormController::class, 'submissions'])->name('experience.forms.submissions');
        Route::get('experience/forms/{form}/attachments/{attachment}', [SupportFormController::class, 'download'])->name('experience.forms.attachments.download');
        Route::put('experience/help-center', [ExperienceController::class, 'updateHelpCenter'])->name('experience.help-center.update');
        Route::post('experience/csat', [SurveyController::class, 'store'])->name('experience.csat.store');
        Route::get('experience/csat/{survey}', [SurveyController::class, 'edit'])->name('experience.csat.edit');
        Route::put('experience/csat/{survey}', [SurveyController::class, 'update'])->name('experience.csat.update');
        Route::put('experience/csat/{survey}/toggle', [SurveyController::class, 'toggle'])->name('experience.csat.toggle');
        Route::delete('experience/csat/{survey}', [SurveyController::class, 'destroy'])->name('experience.csat.destroy');
        Route::post('experience/portal-link', [ExperienceController::class, 'portalLink'])->name('experience.portal-link');
        Route::get('reports', [ReportingController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [ReportingController::class, 'export'])->name('reports.export');
        Route::post('reports/saved', [SavedReportController::class, 'store'])->name('reports.saved.store');
        Route::put('reports/saved/{savedReport}', [SavedReportController::class, 'update'])->name('reports.saved.update');
        Route::delete('reports/saved/{savedReport}', [SavedReportController::class, 'destroy'])->name('reports.saved.destroy');
        Route::get('reports/bot-performance', [BotPerformanceController::class, 'index'])->name('reports.bot-performance');
        Route::post('reports/ai-insight', AIReportInsightController::class)->middleware(['tenant.feature:ai_platform', 'throttle:10,60'])->name('reports.ai-insight');
        Route::get('developer', [GovernanceController::class, 'index'])->name('governance.index');
        Route::post('developer/api-keys', [GovernanceController::class, 'createKey'])->name('governance.api-keys.store');
        Route::put('developer/api-keys/{key}/revoke', [GovernanceController::class, 'revokeKey'])->name('governance.api-keys.revoke');
        Route::post('developer/webhooks', [WebhookController::class, 'store'])->name('governance.webhooks.store');
        Route::put('developer/webhooks/{webhook}', [WebhookController::class, 'update'])->name('governance.webhooks.update');
        Route::put('developer/webhooks/{webhook}/toggle', [WebhookController::class, 'toggle'])->name('governance.webhooks.toggle');
        Route::delete('developer/webhooks/{webhook}', [WebhookController::class, 'destroy'])->name('governance.webhooks.destroy');
        Route::put('developer/webhooks/{webhook}/rotate', [WebhookController::class, 'rotate'])->name('governance.webhooks.rotate');
        Route::post('developer/webhooks/{webhook}/test', [WebhookController::class, 'testDelivery'])->middleware('throttle:10,1')->name('governance.webhooks.test');
        Route::post('developer/retention', [GovernanceController::class, 'saveRetention'])->name('governance.retention.store');
        Route::post('developer/privacy', [GovernanceController::class, 'createPrivacy'])->name('governance.privacy.store');
        Route::post('developer/retention/preview', [GovernanceController::class, 'previewRetention'])->middleware('throttle:10,1')->name('governance.retention.preview');
        Route::post('developer/privacy/{privacy}/approve', [GovernanceController::class, 'approvePrivacy'])->name('governance.privacy.approve');
        Route::post('developer/privacy/{privacy}/reject', [GovernanceController::class, 'rejectPrivacy'])->name('governance.privacy.reject');
        Route::get('developer/privacy/{privacy}/download', [GovernanceController::class, 'downloadPrivacy'])->middleware('signed')->name('governance.privacy.download');
        Route::get('quality', [QualityWorkforceController::class, 'quality'])->name('quality.index');
        Route::post('quality/scorecards', [ScorecardController::class, 'store'])->name('quality.scorecards.store');
        Route::put('quality/scorecards/{scorecard}', [ScorecardController::class, 'update'])->name('quality.scorecards.update');
        Route::put('quality/scorecards/{scorecard}/toggle', [ScorecardController::class, 'toggle'])->name('quality.scorecards.toggle');
        Route::delete('quality/scorecards/{scorecard}', [ScorecardController::class, 'destroy'])->name('quality.scorecards.destroy');
        Route::post('quality/reviews', [ReviewController::class, 'store'])->name('quality.reviews.store');
        Route::put('quality/reviews/{review}', [ReviewController::class, 'update'])->name('quality.reviews.update');
        Route::delete('quality/reviews/{review}', [ReviewController::class, 'destroy'])->name('quality.reviews.destroy');
        Route::post('quality/reviews/{review}/coaching', [CoachingController::class, 'store'])->name('quality.coaching.store');
        Route::put('quality/coaching/{session}/complete', [CoachingController::class, 'complete'])->name('quality.coaching.complete');
        Route::get('workforce', [QualityWorkforceController::class, 'workforce'])->name('workforce.index');
        Route::post('workforce/shifts', [ShiftController::class, 'store'])->name('workforce.shifts.store');
        Route::post('workforce/shifts/copy-week', [ShiftController::class, 'copyWeek'])->name('workforce.shifts.copy-week');
        Route::put('workforce/shifts/{shift}', [ShiftController::class, 'update'])->name('workforce.shifts.update');
        Route::delete('workforce/shifts/{shift}', [ShiftController::class, 'destroy'])->name('workforce.shifts.destroy');
        Route::put('workforce/routing', [ShiftController::class, 'updateRouting'])->name('workforce.routing.update');
        Route::post('workforce/time-off', [TimeOffController::class, 'store'])->name('workforce.time-off.store');
        Route::put('workforce/time-off/{leave}/approve', [TimeOffController::class, 'approve'])->name('workforce.time-off.approve');
        Route::put('workforce/time-off/{leave}/reject', [TimeOffController::class, 'reject'])->name('workforce.time-off.reject');

        // Legacy routes kept for any external bookmarks/links; both areas now
        // live under Administration, consolidated rather than duplicated.
        Route::redirect('/users', '/administration/users')->name('users.index');

        Route::prefix('administration')->name('administration.')->group(function (): void {
            // The overview page is gone; Configuration opens on Users.
            Route::redirect('/', '/administration/users')->name('index');

            Route::post('users/bulk-action', [AdministrationUserController::class, 'bulkAction'])->name('users.bulk-action');
            Route::post('users/{user}/activate', [AdministrationUserController::class, 'activate'])->name('users.activate');
            Route::post('users/{user}/suspend', [AdministrationUserController::class, 'suspend'])->name('users.suspend');
            Route::post('users/{user}/deactivate', [AdministrationUserController::class, 'deactivate'])->name('users.deactivate');
            Route::post('users/{user}/assign-roles', [AdministrationUserController::class, 'assignRoles'])->name('users.assign-roles');
            Route::resource('users', AdministrationUserController::class)->except(['destroy']);
            Route::delete('users/{user}', [AdministrationUserController::class, 'destroy'])->name('users.destroy');

            Route::post('invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('invitations.resend');
            Route::post('invitations/{invitation}/revoke', [InvitationController::class, 'revoke'])->name('invitations.revoke');
            Route::resource('invitations', InvitationController::class)->only(['index', 'create', 'store', 'destroy']);

            Route::post('teams/{team}/members', [TeamController::class, 'addMember'])->name('teams.members.store');
            Route::delete('teams/{team}/members/{user}', [TeamController::class, 'removeMember'])->name('teams.members.destroy');
            Route::post('teams/{team}/set-lead', [TeamController::class, 'setLead'])->name('teams.set-lead');
            Route::post('teams/{team}/archive', [TeamController::class, 'archive'])->name('teams.archive');
            Route::post('teams/{team}/restore', [TeamController::class, 'restore'])->name('teams.restore');
            Route::resource('teams', TeamController::class)->except(['destroy']);
            Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');

            Route::post('departments/{department}/archive', [DepartmentController::class, 'archive'])->name('departments.archive');
            Route::post('departments/{department}/restore', [DepartmentController::class, 'restore'])->name('departments.restore');
            Route::resource('departments', DepartmentController::class)->except(['show', 'destroy']);
            Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

            Route::resource('roles', RoleController::class)->except(['show', 'destroy']);
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

            Route::get('workspace/{group?}', [WorkspaceSettingsController::class, 'edit'])->name('workspace.edit');
            Route::put('workspace/{group}', [WorkspaceSettingsController::class, 'update'])->name('workspace.update');

            Route::resource('business-hours', BusinessHourController::class)->except(['show']);
            Route::resource('holidays', HolidayController::class)->except(['show']);
        });

        Route::prefix('connections')->name('connections.')->group(function (): void {
            // GET only — Route::redirect() matches every HTTP method, which would
            // shadow the POST '/' store route registered below.
            Route::get('', fn () => redirect()->route('tenant.admin.connections.index'));
            Route::get('all', [ConnectionController::class, 'index'])->name('index');
            Route::get('create', [ConnectionController::class, 'create'])->name('create');
            Route::post('/', [ConnectionController::class, 'store'])->name('store');

            Route::get('apps', [IntegrationCatalogController::class, 'index'])->name('apps.index');
            Route::get('apps/{integration:key}', [IntegrationCatalogController::class, 'show'])->name('apps.show');

            Route::get('data-sources', [DataSourceController::class, 'index'])->name('data-sources.index');
            Route::post('data-sources/{dataSource}/sync', [DataSourceController::class, 'sync'])->name('data-sources.sync');
            Route::post('resources/{resource}/data-sources', [DataSourceController::class, 'store'])->name('resources.data-sources.store');
            Route::post('data-sources/{dataSource}/database-config', [DatabaseConfigController::class, 'store'])->name('data-sources.database-config.store');

            Route::get('api', [OperationsController::class, 'api'])->name('api.index');
            Route::get('databases', [OperationsController::class, 'databases'])->name('databases.index');
            Route::get('webhooks', [OperationsController::class, 'webhooks'])->name('webhooks.index');
            Route::post('webhooks/events/{event}/replay', [WebhookEventController::class, 'replay'])->name('webhooks.events.replay');
            Route::get('mcp', [OperationsController::class, 'mcp'])->name('mcp.index');
            Route::get('sync-jobs', [OperationsController::class, 'syncJobs'])->name('sync-jobs.index');
            Route::post('sync-jobs/{syncRun}/retry', [SyncRunController::class, 'retry'])->name('sync-jobs.retry');
            Route::get('logs', [OperationsController::class, 'logs'])->name('logs.index');
            Route::get('failed', [OperationsController::class, 'failed'])->name('failed.index');
            Route::get('credentials', [OperationsController::class, 'credentials'])->name('credentials.index');
            Route::post('credentials/{credential}/rotate', [CredentialController::class, 'rotate'])->name('credentials.rotate');
            Route::post('credentials/{credential}/revoke', [CredentialController::class, 'revoke'])->name('credentials.revoke');
            Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
            Route::post('{connection}/permissions/agents', [PermissionController::class, 'storeAgent'])->name('permissions.agents.store');
            Route::post('{connection}/permissions/workflows', [PermissionController::class, 'storeWorkflow'])->name('permissions.workflows.store');
            Route::post('{connection}/permissions/access-grants', [PermissionController::class, 'storeAccessGrant'])->name('permissions.access-grants.store');
            Route::post('resources/{resource}/permissions', [PermissionController::class, 'storeResourceGrant'])->name('permissions.resources.store');
            Route::delete('permissions/agents/{grant}', [PermissionController::class, 'destroyAgent'])->name('permissions.agents.destroy');
            Route::delete('permissions/workflows/{grant}', [PermissionController::class, 'destroyWorkflow'])->name('permissions.workflows.destroy');
            Route::delete('permissions/access-grants/{grant}', [PermissionController::class, 'destroyAccessGrant'])->name('permissions.access-grants.destroy');
            Route::delete('resource-permissions/{grant}', [PermissionController::class, 'destroyResourceGrant'])->name('permissions.resources.destroy');
            Route::get('settings', [OperationsController::class, 'settings'])->name('settings.index');
            Route::put('settings', [OperationsController::class, 'updateSettings'])->name('settings.update');
            Route::put('settings/oauth-clients', [OperationsController::class, 'updateOAuthClient'])->name('settings.oauth-clients.update');
            Route::post('oauth/start', [OAuthAuthorizationController::class, 'start'])->name('oauth.start');

            Route::post('{connection}/test', [ConnectionController::class, 'test'])->name('test');
            Route::post('{connection}/discover', [ConnectionController::class, 'discover'])->name('discover');
            Route::post('{connection}/sync', [ConnectionController::class, 'sync'])->name('sync');
            Route::post('{connection}/reconnect', [ConnectionController::class, 'reconnect'])->name('reconnect');
            Route::post('{connection}/retry-failed-sync', [ConnectionController::class, 'retryFailedSync'])->name('retry-failed-sync');
            Route::post('{connection}/api-operations', [ApiOperationController::class, 'store'])->name('api-operations.store');
            Route::delete('api-operations/{operation}', [ApiOperationController::class, 'destroy'])->name('api-operations.destroy');
            Route::post('{connection}/mcp-tools', [McpToolController::class, 'store'])->name('mcp-tools.store');
            Route::put('{connection}/mcp-tools/{tool}', [McpToolController::class, 'update'])->name('mcp-tools.update');
            Route::post('{connection}/actions/{action}/execute', [ConnectionController::class, 'executeAction'])->name('actions.execute');
            Route::post('{connection}/disable', [ConnectionController::class, 'disable'])->name('disable');
            Route::post('{connection}/enable', [ConnectionController::class, 'enable'])->name('enable');
            Route::get('{connection}/edit', [ConnectionController::class, 'edit'])->name('edit');
            Route::put('{connection}', [ConnectionController::class, 'update'])->name('update');
            Route::delete('{connection}', [ConnectionController::class, 'destroy'])->name('destroy');
            Route::get('{connection}', [ConnectionController::class, 'show'])->name('show');
        });

        Route::prefix('ai')->name('ai.')->middleware('tenant.feature:ai_platform')->group(function (): void {
            Route::get('/', AIOverviewController::class)->name('index');
            Route::get('agents', [AIAgentController::class, 'index'])->name('agents.index');
            Route::post('agents', [AIAgentController::class, 'store'])->name('agents.store');
            Route::put('agents/{agent}', [AIAgentController::class, 'update'])->name('agents.update');
            Route::post('agents/{agent}/deploy', [AIAgentController::class, 'deploy'])->name('agents.deploy');
            Route::post('agents/{agent}/pause', [AIAgentController::class, 'pause'])->name('agents.pause');
            Route::post('agents/{agent}/versions/{version}/restore', [AIAgentController::class, 'restore'])->name('agents.versions.restore');
            Route::put('agents/{agent}/tools', [AIAgentController::class, 'updateTools'])->name('agents.tools.update');
            Route::put('agents/{agent}/channels', [AIAgentController::class, 'updateChannels'])->name('agents.channels.update');
            Route::get('playground', [AIPlaygroundController::class, 'index'])->name('playground.index');
            Route::post('playground', [AIPlaygroundController::class, 'run'])->middleware('throttle:15,1')->name('playground.run');
            Route::post('playground/stream', [AIPlaygroundController::class, 'stream'])->middleware('throttle:15,1')->name('playground.stream');
            Route::post('playground/cancel', [AIPlaygroundController::class, 'cancel'])->middleware('throttle:30,1')->name('playground.cancel');
            Route::get('prompts', [AIPromptController::class, 'index'])->name('prompts.index');
            Route::post('prompts', [AIPromptController::class, 'store'])->name('prompts.store');
            Route::put('prompts/{prompt}', [AIPromptController::class, 'update'])->name('prompts.update');
            Route::post('prompts/{prompt}/publish', [AIPromptController::class, 'publish'])->name('prompts.publish');
            Route::get('approvals', [AIApprovalController::class, 'index'])->name('approvals.index');
            Route::post('approvals/{approval}/approve', [AIApprovalController::class, 'approve'])->name('approvals.approve');
            Route::post('approvals/{approval}/reject', [AIApprovalController::class, 'reject'])->name('approvals.reject');
            Route::get('usage', [AIOperationsController::class, 'usage'])->name('usage.index');
            Route::get('logs', [AIOperationsController::class, 'logs'])->name('logs.index');
            Route::get('evaluations', [AIEvaluationController::class, 'index'])->name('evaluations.index');
            Route::post('evaluations', [AIEvaluationController::class, 'storeSuite'])->name('evaluations.store');
            Route::post('evaluations/{suite}/cases', [AIEvaluationController::class, 'storeCase'])->name('evaluations.cases.store');
            Route::post('evaluations/{suite}/run', [AIEvaluationController::class, 'run'])->middleware('throttle:5,60')->name('evaluations.run');
            Route::get('providers', [AIProviderController::class, 'index'])->name('providers.index');
            Route::post('providers', [AIProviderController::class, 'store'])->name('providers.store');
            Route::put('providers/{provider}', [AIProviderController::class, 'update'])->name('providers.update');
            Route::post('providers/{provider}/test', [AIProviderController::class, 'test'])
                ->middleware('throttle:10,60')->name('providers.test');
            Route::delete('providers/{provider}', [AIProviderController::class, 'destroy'])->name('providers.destroy');
            Route::get('settings', [AISettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [AISettingsController::class, 'update'])->name('settings.update');
            Route::post('suggestions/{suggestion}/feedback', [AIInboxCopilotController::class, 'feedback'])->name('suggestions.feedback');
        });

        /*
        |------------------------------------------------------------------
        | Knowledge Base
        |------------------------------------------------------------------
        |
        | Route model binding is deliberately NOT used here. Every knowledge
        | resource is addressed by UUID and resolved inside the controller
        | through ResolvesKnowledgeScope, which checks the actor's access
        | grants as part of the lookup — a record the user may not reach 404s
        | instead of loading and then being rejected.
        |
        */
        Route::prefix('knowledge')->name('knowledge.')->group(function (): void {
            Route::get('/', KnowledgeOverviewController::class)->name('index');

            // Static segments are registered before the {knowledgeBase}
            // wildcard so that /knowledge/bases/create is not swallowed by it.
            Route::prefix('bases')->name('bases.')->group(function (): void {
                Route::get('/', [KnowledgeBaseController::class, 'index'])->name('index');
                Route::get('create', [KnowledgeBaseController::class, 'create'])->name('create');
                Route::post('/', [KnowledgeBaseController::class, 'store'])->name('store');
                Route::get('{knowledgeBase}', [KnowledgeBaseController::class, 'show'])->name('show');
                Route::get('{knowledgeBase}/edit', [KnowledgeBaseController::class, 'edit'])->name('edit');
                Route::put('{knowledgeBase}', [KnowledgeBaseController::class, 'update'])->name('update');
                Route::get('{knowledgeBase}/impact', [KnowledgeBaseController::class, 'impact'])->name('impact');
                Route::post('{knowledgeBase}/archive', [KnowledgeBaseController::class, 'archive'])->name('archive');
                Route::post('{knowledgeBase}/restore', [KnowledgeBaseController::class, 'restore'])->name('restore');
                Route::post('{knowledgeBase}/reindex', [KnowledgeBaseController::class, 'reindex'])->name('reindex');
                Route::delete('{knowledgeBase}', [KnowledgeBaseController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('documents')->name('documents.')->group(function (): void {
                Route::get('/', [KnowledgeDocumentController::class, 'index'])->name('index');
                Route::post('/', [KnowledgeDocumentController::class, 'store'])->name('store');
                Route::get('{document}', [KnowledgeDocumentController::class, 'show'])->name('show');
                // Signed: the URL is short-lived, and the policy is re-checked
                // inside the controller regardless of the signature.
                Route::get('{document}/download', [KnowledgeDocumentController::class, 'download'])
                    ->middleware('signed')
                    ->name('download');
                Route::post('{document}/reindex', [KnowledgeDocumentController::class, 'reindex'])->name('reindex');
                Route::delete('{document}', [KnowledgeDocumentController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('websites')->name('websites.')->group(function (): void {
                Route::get('/', [KnowledgeWebsiteController::class, 'index'])->name('index');
                Route::post('/', [KnowledgeWebsiteController::class, 'store'])->name('store');
            });

            Route::prefix('faqs')->name('faqs.')->group(function (): void {
                Route::get('/', [KnowledgeFaqController::class, 'index'])->name('index');
                Route::post('/', [KnowledgeFaqController::class, 'store'])->name('store');
                Route::post('import', [KnowledgeFaqController::class, 'import'])->name('import');
                Route::put('{faq}', [KnowledgeFaqController::class, 'update'])->name('update');
                Route::post('{faq}/publish', [KnowledgeFaqController::class, 'publish'])->name('publish');
                Route::delete('{faq}', [KnowledgeFaqController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('articles')->name('articles.')->group(function (): void {
                Route::get('/', [KnowledgeArticleController::class, 'index'])->name('index');
                Route::get('review-queue', [KnowledgeArticleController::class, 'reviewQueue'])->name('review-queue');
                Route::post('/', [KnowledgeArticleController::class, 'store'])->name('store');
                Route::put('{article}', [KnowledgeArticleController::class, 'update'])->name('update');
                Route::post('{article}/submit-for-review', [KnowledgeArticleController::class, 'submitForReview'])->name('submit-for-review');
                Route::post('{article}/approve', [KnowledgeArticleController::class, 'approve'])->name('approve');
                Route::post('{article}/reject', [KnowledgeArticleController::class, 'reject'])->name('reject');
                Route::post('{article}/archive', [KnowledgeArticleController::class, 'archive'])->name('archive');
                Route::post('{article}/restore', [KnowledgeArticleController::class, 'restore'])->name('restore');
                Route::get('{article}/versions', [KnowledgeArticleController::class, 'versions'])->name('versions');
                Route::post('{article}/versions/{version}/restore', [KnowledgeArticleController::class, 'restoreVersion'])->name('versions.restore');
                Route::delete('{article}', [KnowledgeArticleController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('text-sources')->name('text-sources.')->group(function (): void {
                Route::get('/', [KnowledgeManualTextController::class, 'index'])->name('index');
                Route::post('/', [KnowledgeManualTextController::class, 'store'])->name('store');
            });

            Route::prefix('collections')->name('collections.')->group(function (): void {
                Route::get('/', [KnowledgeCollectionController::class, 'index'])->name('index');
                Route::post('/', [KnowledgeCollectionController::class, 'store'])->name('store');
                Route::put('{collection}', [KnowledgeCollectionController::class, 'update'])->name('update');
                Route::delete('{collection}', [KnowledgeCollectionController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('sources')->name('sources.')->group(function (): void {
                Route::get('/', [KnowledgeSourceController::class, 'index'])->name('index');
                Route::get('{source}', [KnowledgeSourceController::class, 'show'])->name('show');
                Route::post('{source}/sync', [KnowledgeSourceController::class, 'sync'])->name('sync');
                Route::post('{source}/disable', [KnowledgeSourceController::class, 'disable'])->name('disable');
                Route::post('{source}/enable', [KnowledgeSourceController::class, 'enable'])->name('enable');
                Route::delete('{source}', [KnowledgeSourceController::class, 'destroy'])->name('destroy');
            });

            Route::get('processing', [KnowledgeOperationsController::class, 'processing'])->name('processing.index');
            Route::post('processing/{job}/cancel', [KnowledgeOperationsController::class, 'cancelJob'])->name('processing.cancel');

            Route::get('failed', [KnowledgeOperationsController::class, 'failures'])->name('failed.index');
            Route::get('failed/{failure}/details', [KnowledgeOperationsController::class, 'failureDetails'])->name('failed.details');
            Route::post('failed/{failure}/retry', [KnowledgeOperationsController::class, 'retryFailure'])->name('failed.retry');
            Route::post('failed/{failure}/dismiss', [KnowledgeOperationsController::class, 'dismissFailure'])->name('failed.dismiss');

            Route::get('playground', [KnowledgePlaygroundController::class, 'index'])->name('playground.index');
            Route::post('playground/retrieve', [KnowledgePlaygroundController::class, 'retrieve'])->name('playground.retrieve');

            Route::get('analytics', [KnowledgeOperationsController::class, 'analytics'])->name('analytics.index');
            Route::post('analytics/gaps/{gap}', [KnowledgeOperationsController::class, 'resolveGap'])->name('analytics.gaps.resolve');

            Route::get('settings', [KnowledgeSettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [KnowledgeSettingsController::class, 'update'])->name('settings.update');
        });
    });

    Route::redirect('/tenant/admin', '/dashboard');
    Route::redirect('/tenant/admin/dashboard', '/dashboard');
    Route::get('/tenant/admin/{path}', [LegacyPathRedirectController::class, 'tenant'])
        ->where('path', '.*');

    Route::redirect('/tenant/dashboard', '/dashboard')
        ->middleware('auth:tenant')
        ->name('tenant.legacy-dashboard');
});
