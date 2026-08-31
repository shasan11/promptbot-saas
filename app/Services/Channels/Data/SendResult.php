<?php

namespace App\Services\Channels\Data;

final readonly class SendResult
{
    private function __construct(
        public bool $successful,
        public ?string $providerMessageId = null,
        public ?string $error = null,
        public ?string $errorCode = null,
        // Adapters catch their own exceptions and never distinguish a
        // dropped connection from a provider outright rejecting the
        // message, so this defaults true: retrying a genuinely permanent
        // failure a handful of times with backoff is cheap, whereas never
        // retrying a transient one leaves a real customer message stuck.
        // An adapter that *does* know a failure is permanent (invalid
        // recipient, bad payload) should pass retryable: false explicitly.
        public bool $retryable = true,
    ) {}

    public static function sent(?string $providerMessageId = null): self
    {
        return new self(true, $providerMessageId);
    }

    public static function failed(string $error, ?string $errorCode = null, bool $retryable = true): self
    {
        return new self(false, error: $error, errorCode: $errorCode, retryable: $retryable);
    }
}
