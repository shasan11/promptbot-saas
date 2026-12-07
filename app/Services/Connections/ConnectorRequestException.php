<?php

namespace App\Services\Connections;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/**
 * A provider call that failed, with the error code the rest of the module
 * understands (HTTP_429, TIMEOUT, CIRCUIT_OPEN, ...). RetryPolicyService
 * classifies the code; SyncService and ConnectionActionExecutionService store
 * it on the sync run or action execution.
 *
 * Messages are written for the workspace admin and never include the
 * request's credentials or the full response body.
 */
class ConnectorRequestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    public static function fromResponse(Response $response, string $provider): self
    {
        $status = $response->status();
        $reason = match (true) {
            $status === 401 => 'rejected the credentials',
            $status === 403 => 'refused access to this resource',
            $status === 404 => 'could not find the requested resource',
            $status === 429 => 'is rate limiting requests',
            $status >= 500 => 'is having problems',
            default => 'rejected the request',
        };

        return new self("{$provider} {$reason} (HTTP {$status}).", 'HTTP_'.$status, $status);
    }

    public static function network(ConnectionException $exception, string $provider, int $timeoutSeconds): self
    {
        // cURL error 28 is a timeout; anything else is a network failure.
        if (str_contains($exception->getMessage(), 'cURL error 28') || stripos($exception->getMessage(), 'timed out') !== false) {
            return new self("{$provider} did not respond within {$timeoutSeconds} seconds.", 'TIMEOUT', previous: $exception);
        }

        return new self("PromptBot could not reach {$provider}.", 'NETWORK_ERROR', previous: $exception);
    }
}
