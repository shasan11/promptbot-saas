<?php

namespace App\Models\Connections\Concerns;

use App\Models\Connections\Connection;
use App\Services\Connections\ConnectionVisibilityService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Applies connection visibility to route model binding, so a URL pointing at
 * an owner-only connection (or at anything belonging to one) answers 404 for
 * users who cannot see it, exactly as if it did not exist.
 *
 * Models using this trait either are a Connection or have a `connection`
 * relation.
 */
trait RespectsConnectionVisibility
{
    public function resolveRouteBinding($value, $field = null)
    {
        $model = parent::resolveRouteBinding($value, $field);

        if (! $model) {
            return null;
        }

        $user = auth('tenant')->user();
        // Not `$model->connection`: inside the model's own scope that reads
        // Eloquent's protected `$connection` property (the database
        // connection name) instead of the relation.
        $connection = $model instanceof Connection ? $model : $model->getRelationValue('connection');

        if (! app(ConnectionVisibilityService::class)->canSee($connection, $user)) {
            throw (new ModelNotFoundException)->setModel(static::class, [$value]);
        }

        return $model;
    }
}
