# Outbound delivery

How a reply — human, autonomous AI, or bot — actually reaches a customer, and what happens when that fails partway through.

## The problem this replaces

Every outbound path used to call the channel adapter directly and update the message row in the same breath:

```
create Message(status=pending)
  -> call adapter->send() [network I/O]
  -> update Message(status=sent/failed)
```

A crash between the network call succeeding and the database write meant no record an attempt had even happened. A transient failure (timeout, rate limit, a momentary 5xx) was marked permanently `failed` with no retry — a human had to notice and resend by hand.

## OutboundDeliveryService

Every send now routes through `App\Services\Channels\OutboundDeliveryService`, which wraps the same adapter call with a durable `outbound_deliveries` row (one per message, keyed by `idempotency_key = "message:{id}"`, unique — a duplicate dispatch for the same message can never create a second row or send twice).

**States** (`App\Enums\Inbox\OutboundDeliveryStatus`): `queued` -> `processing` -> `delivered` (terminal) or `retry_scheduled` (loops back to `processing` when due) or `failed` (terminal, exhausted retries or classified non-retryable) or `cancelled`.

**Retry/backoff**: exponential with jitter, capped at 30 minutes — `min(60 * 2^(attempt-1), 1800) + random(0,30)` seconds. `max_attempts` defaults to 5. Whether a failure is retried at all is decided by `SendResult::$retryable`, set by `ProviderErrorClassifier`/channel adapters (a 429 or 5xx is retryable; a 401 or a hard "invalid recipient" is not).

**Idempotency guarantee**: `send()` and `retry()` both re-check the delivery's status inside a locked transaction before calling the adapter — a delivery already `delivered` short-circuits to a synthetic success without ever calling the provider a second time, even if two workers race on the same message.

**Network calls happen outside any transaction.** The delivery row is locked, read, and marked `processing` in one short transaction; the actual HTTP call to the provider happens after that transaction commits; the result is persisted in a second short write. Holding a database lock across a network call the provider might take seconds to answer was exactly the kind of thing this replaces.

## Recovery

`messages:recover-pending` (scheduled every 5 minutes) finds deliveries that are either:

- `processing` and stale (`started_at` older than `--stuck-after` minutes, default 15) — the crash-recovery case, where a worker died mid-send and nothing ever recorded the outcome.
- `retry_scheduled` with `next_attempt_at` in the past — the transient-failure case.

Each is replayed via `OutboundDeliveryService::retry()`, which reloads the message and channel and re-sends the **exact payload captured at creation time** (stored as JSON on the delivery row), not a payload reconstructed from the conversation's current state — so a retry after the conversation changed still sends what the original caller decided to send.

```bash
php artisan messages:recover-pending --tenant=acme --stuck-after=15
```

## Call sites

All three existing send paths were changed to call `OutboundDeliveryService::send()` instead of `ChannelManager::adapter()->send()` directly — none of their own status-update logic changed, which is why the pre-existing regression suite for those paths (27 tests across `AIPlatformHardeningTest`, `AutonomousSendGateTest`, `ConversationControlTest`) passed unmodified:

- `App\Services\Inbox\ConversationReplyPoster` — bot/deterministic replies (no `Suggestion` row).
- `App\Services\Inbox\ConversationService::reply()` — a human agent's reply.
- `App\Services\AI\AutonomousReplyService::send()` — an autonomous AI reply. A retryable failure here deliberately leaves the `Suggestion` in its prior status rather than `Failed`, since recovery may still complete the send.

## Operational visibility

`promptbot:health` reports, per tenant, the count of outbound deliveries stuck `processing` past the staleness window — not itself a hard failure (recovery resolves these on its own schedule), but a signal that the recovery command has stopped running if the count keeps growing. See `docs/TROUBLESHOOTING.md`.

## Tests

`tests/Feature/Tenant/Inbox/OutboundDeliveryServiceTest.php` (8 tests): successful send, duplicate-send idempotency, retryable-failure scheduling, non-retryable immediate failure, retry after exhausting max attempts, retry of an already-delivered row never re-calling the adapter, and both crash-recovery scenarios via `messages:recover-pending`.
