<?php

namespace App\Http\Controllers\Tenant\Admin\Reporting;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Reporting\SavedReportRequest;
use App\Models\Reporting\SavedReport;
use App\Services\Reporting\ConversationReportCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SavedReportController extends Controller
{
    use ManagesModuleRecords;

    public function store(SavedReportRequest $request, ConversationReportCsv $reports): RedirectResponse
    {
        $data = $request->payload($reports);
        DB::transaction(function () use ($request, $data): void {
            $record = SavedReport::create($data + ['report_type' => 'conversations', 'created_by' => $request->user('tenant')->id]);
            $this->recordChange($record, 'saved_report.created', 'Report view saved.', new: $this->auditValues($record));
        });

        return back()->with('status', 'Report view saved.');
    }

    public function update(SavedReportRequest $request, SavedReport $savedReport, ConversationReportCsv $reports): RedirectResponse
    {
        $data = $request->payload($reports);
        DB::transaction(function () use ($request, $savedReport, $data): void {
            $record = SavedReport::lockForUpdate()->findOrFail($savedReport->id);
            abort_unless($record->created_by === $request->user('tenant')->id, 403);
            $old = $this->auditValues($record);
            $record->update($data);
            $this->recordChange($record, 'saved_report.updated', 'Report view updated.', $old, $this->auditValues($record));
        });

        return back()->with('status', 'Report view updated.');
    }

    public function destroy(Request $request, SavedReport $savedReport): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('reports.view') && $savedReport->created_by === $request->user('tenant')->id, 403);

        return $this->removeRecord($request, $savedReport, 'reports.export', 'saved_report.deleted', 'Saved report removed.');
    }

    private function auditValues(SavedReport $report): array
    {
        return $report->only(['name', 'filters', 'columns', 'schedule']) + ['recipient_count' => count($report->recipients ?? [])];
    }
}
