<?php

namespace App\Contracts\Connections;

use App\Models\Connections\Connection;

/**
 * A connector whose credentials expire and can be renewed (OAuth access
 * tokens). Called before each provider call; does nothing while the current
 * credential is still valid.
 */
interface RefreshesCredentials
{
    public function refreshCredentials(Connection $connection): void;
}
