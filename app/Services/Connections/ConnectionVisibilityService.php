<?php

namespace App\Services\Connections;

use App\Models\Connections\Connection;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who can see a connection.
 *
 * "workspace" connections are visible to everyone who has the relevant
 * Connections permission. "owner_only" connections are visible only to:
 *
 *  - the owner (`owner_user_id`) and members of the owning team;
 *  - anyone covered by an unexpired connection access grant (user, team,
 *    role or workspace subject);
 *  - anyone who can manage connection permissions, since they need to see a
 *    connection to grant access to it.
 *
 * With no signed-in user (queued jobs, developer API keys, the scheduler)
 * nothing is filtered: those paths are authorized by their own scopes.
 */
class ConnectionVisibilityService
{
    public const WORKSPACE = 'workspace';

    public const OWNER_ONLY = 'owner_only';

    public const OPTIONS = [self::WORKSPACE, self::OWNER_ONLY];

    public function seesEverything(?User $user): bool
    {
        return ! $user || $user->can('connections.permissions.manage');
    }

    public function canSee(?Connection $connection, ?User $user): bool
    {
        if (! $connection || $this->seesEverything($user)) {
            return true;
        }

        return $this->applyScope(Connection::query()->whereKey($connection->getKey()), $user)->exists();
    }

    /**
     * Restricts a query on `connections` to the rows the user can see.
     */
    public function applyScope(Builder $query, ?User $user): Builder
    {
        if ($this->seesEverything($user)) {
            return $query;
        }

        $teamIds = $user->teams()->pluck('teams.id')->all();
        $roleIds = $user->roles()->pluck('roles.id')->all();
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $query) use ($user, $teamIds, $roleIds, $table): void {
            $query->where("{$table}.visibility", '!=', self::OWNER_ONLY)
                ->orWhere("{$table}.owner_user_id", $user->id)
                ->when($teamIds !== [], fn (Builder $query) => $query->orWhereIn("{$table}.owner_team_id", $teamIds))
                ->orWhereHas('accessGrants', function (Builder $grants) use ($user, $teamIds, $roleIds): void {
                    $grants
                        ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                        ->where(function (Builder $q) use ($user, $teamIds, $roleIds): void {
                            $q->where('subject_type', 'workspace')
                                ->orWhere(fn (Builder $q) => $q->where('subject_type', 'user')->where('subject_id', $user->id))
                                ->when($teamIds !== [], fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->where('subject_type', 'team')->whereIn('subject_id', $teamIds)))
                                ->when($roleIds !== [], fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->where('subject_type', 'role')->whereIn('subject_id', $roleIds)));
                        });
                });
        });
    }

    /**
     * Restricts a query on a table with a `connection_id` column. Rows with no
     * connection (for example workspace-level logs) stay visible.
     */
    public function applyRelatedScope(Builder $query, ?User $user, string $column = 'connection_id'): Builder
    {
        if ($this->seesEverything($user)) {
            return $query;
        }

        $qualified = str_contains($column, '.') ? $column : $query->getModel()->getTable().'.'.$column;

        return $query->where(function (Builder $query) use ($qualified, $user): void {
            $query->whereNull($qualified)
                ->orWhereIn($qualified, $this->applyScope(Connection::query(), $user)->select('connections.id'));
        });
    }

    public function canChangeVisibility(Connection $connection, User $user): bool
    {
        return (int) $connection->owner_user_id === (int) $user->id
            || $user->can('connections.permissions.manage');
    }
}
