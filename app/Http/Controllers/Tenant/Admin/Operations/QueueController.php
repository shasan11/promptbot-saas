<?php

namespace App\Http\Controllers\Tenant\Admin\Operations;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Operations\QueueRequest;
use App\Models\Operations\SupportQueue;
use App\Services\Operations\OpenSupportWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QueueController extends Controller
{
    use ManagesModuleRecords;

    public function store(QueueRequest $request): RedirectResponse
    {
        return $this->createRecord(SupportQueue::class, $request->validated() + ['created_by' => $request->user('tenant')->id], 'queue.created', 'Queue created.');
    }

    public function update(QueueRequest $request, SupportQueue $queue): RedirectResponse
    {
        return $this->changeRecord($queue, $request->validated(), 'queue.updated', 'Queue saved.');
    }

    public function toggle(Request $request, SupportQueue $queue): RedirectResponse
    {
        return $this->changeActive($request, $queue, 'operations.manage', 'queue.toggled');
    }

    public function destroy(Request $request, SupportQueue $queue): RedirectResponse
    {
        return $this->removeRecord($request, $queue, 'operations.manage', 'queue.deleted', 'Queue deleted.', app(OpenSupportWork::class)->ensureQueueUnused(...));
    }

    public function reassign(Request $request, SupportQueue $queue, OpenSupportWork $work): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('operations.manage'), 403);
        $uuid = $request->validate(['destination' => ['required', 'uuid']])['destination'];
        $count = $work->reassignQueue($queue, $uuid);

        return back()->with('status', "{$count} open conversations and tickets reassigned.");
    }
}
