<?php

namespace App\Http\Controllers\Tenant\Admin\Reporting;

use App\Http\Controllers\Controller;
use App\Models\AI\Suggestion;
use App\Models\Inbox\Conversation;
use App\Models\Reporting\SavedReport;
use App\Models\Ticket\Ticket;
use App\Services\Reporting\ConversationReportCsv;
use App\Services\SaaS\TenantFeatureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingController extends Controller
{
    public function index(Request $request, TenantFeatureService $features, ConversationReportCsv $csv): Response
    {
        $actor = $request->user('tenant');
        abort_unless($actor->can('reports.view'), 403);
        $filters = $csv->filters($this->dates($request));
        $range = $csv->range($filters);
        $conversations = Conversation::whereBetween('created_at', $range);
        $tickets = Ticket::whereBetween('created_at', $range);
        $aiEnabled = $actor->can('ai.copilot.use') && $features->enabled('ai_platform');
        $insight = $aiEnabled ? Suggestion::where('resource_type', 'reporting')->where('type', 'report_insight')->latest()->first() : null;
        $canSave = $actor->can('reports.export');

        return Inertia::render('Tenant/Admin/Reporting/Index', [
            'filters' => $filters, 'ai' => $aiEnabled ? ['insight' => $insight?->only(['text', 'created_at'])] : null,
            'metrics' => [
                'conversations' => (clone $conversations)->count(),
                'tickets' => (clone $tickets)->count(),
                'resolved_conversations' => (clone $conversations)->whereIn('status', ['resolved', 'closed'])->count(),
                'resolved_tickets' => (clone $tickets)->whereHas('status', fn ($query) => $query->whereIn('category', ['resolved', 'closed']))->count(),
                'first_response_minutes' => (float) ((clone $conversations)->whereNotNull('first_response_at')
                    ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, first_message_at, first_response_at)) as minutes')->value('minutes') ?? 0),
                'csat' => (float) (DB::table('csat_responses')->whereBetween('submitted_at', $range)->avg('rating') ?? 0),
                'sla_breaches' => DB::table('sla_instances')->whereBetween('created_at', $range)->whereNotNull('breached_at')->count(),
            ],
            'byChannel' => Conversation::whereBetween('conversations.created_at', $range)->join('channels', 'channels.id', '=', 'conversations.channel_id')
                ->selectRaw('channels.name label, count(*) total')->groupBy('channels.id', 'channels.name')->orderByDesc('total')->get(),
            'byStatus' => (clone $conversations)->selectRaw('status label, count(*) total')->groupBy('status')->get(),
            'agents' => DB::table('users')->leftJoin('conversations', 'conversations.assignee_id', '=', 'users.id')->where('users.status', 'active')
                ->selectRaw('users.id, users.name, count(conversations.id) assigned')->groupBy('users.id', 'users.name')->orderByDesc('assigned')->get(),
            'savedReports' => $canSave
                ? SavedReport::where('created_by', $actor->id)->where('report_type', 'conversations')->latest()->get(['public_uuid', 'name', 'filters', 'columns', 'schedule', 'recipients'])
                : [],
            'reportColumns' => ConversationReportCsv::COLUMNS,
            'reportTimezone' => $csv->timezone(),
            'canSaveReports' => $canSave,
        ]);
    }

    public function export(Request $request, ConversationReportCsv $csv): StreamedResponse
    {
        abort_unless($request->user('tenant')->can('reports.view'), 403);

        return $csv->download($this->dates($request));
    }

    private function dates(Request $request): array
    {
        return $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
    }
}
