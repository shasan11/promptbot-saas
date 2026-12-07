<?php

namespace App\Services\Customer;

use App\Models\Customer\Contact;
use App\Models\User;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ContactListMembership
{
    public function options(?Contact $contact = null): Collection
    {
        $lists = DB::table('contact_lists')->orderBy('name')->get(['id', 'public_uuid', 'name', 'active']);
        $memberships = $contact
            ? DB::table('contact_list_members')->where('contact_id', $contact->id)->pluck('contact_list_id')->flip()
            : collect();

        return $lists->map(fn ($list) => [
            'public_uuid' => $list->public_uuid,
            'name' => $list->name,
            'active' => (bool) $list->active,
            'member' => $memberships->has($list->id),
        ]);
    }

    public function contacts(object $list): Builder
    {
        return Contact::whereIn('id', DB::table('contact_list_members')->where('contact_list_id', $list->id)->select('contact_id'));
    }

    public function find(string $uuid): object
    {
        $list = DB::table('contact_lists')->where('public_uuid', $uuid)->first();
        abort_unless($list, 404);

        return $list;
    }

    public function change(object $list, Builder $contacts, bool $adding, User $actor): int
    {
        return DB::transaction(function () use ($list, $contacts, $adding, $actor): int {
            $count = 0;
            $contacts->select('id')->chunkById(500, function (Collection $batch) use ($list, $adding, $actor, &$count): void {
                $ids = $batch->modelKeys();
                if (! $adding) {
                    $count += DB::table('contact_list_members')->where('contact_list_id', $list->id)->whereIn('contact_id', $ids)->delete();

                    return;
                }
                $count += DB::table('contact_list_members')->insertOrIgnore(array_map(fn ($id) => [
                    'contact_list_id' => $list->id, 'contact_id' => $id,
                    'added_by' => $actor->id, 'created_at' => now(),
                ], $ids));
            });
            app(TenantAuditLogService::class)->record(
                $adding ? 'contact_list.members_added' : 'contact_list.members_removed', $actor,
                $adding ? 'Members added to contact list.' : 'Members removed from contact list.',
                subjectType: 'contact_list', subjectLabel: $list->public_uuid, metadata: ['count' => $count],
            );

            return $count;
        });
    }
}
