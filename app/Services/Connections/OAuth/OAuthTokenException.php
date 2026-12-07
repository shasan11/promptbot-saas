<?php

namespace App\Services\Connections\OAuth;

use RuntimeException;

/**
 * The provider's token endpoint refused a code exchange or refresh.
 * `$providerError` is the OAuth error code (invalid_grant, invalid_client,
 * ...) or HTTP_<status> when the provider gave none.
 */
class OAuthTokenException extends RuntimeException
{
    public function __construct(public readonly string $providerError, string $message)
    {
        parent::__construct($message);
    }

    /** The refresh token is revoked or expired: only reconnecting helps. */
    public function needsReconnect(): bool
    {
        return in_array($this->providerError, ['invalid_grant', 'invalid_refresh_token', 'token_revoked', 'invalid_token'], true);
    }
}
