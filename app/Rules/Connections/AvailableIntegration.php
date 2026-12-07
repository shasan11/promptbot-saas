<?php

namespace App\Rules\Connections;

use App\Models\Connections\ConnectionIntegration;
use App\Services\Connections\ConnectorManager;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses new connections to an app whose connector is not built yet, so a
 * workspace cannot set up something that would only ever fail.
 */
class AvailableIntegration implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $integration = ConnectionIntegration::query()->find($value);

        if ($integration && ! app(ConnectorManager::class)->isAvailable($integration)) {
            $fail("{$integration->name} is coming soon and cannot be connected yet.");
        }
    }
}
