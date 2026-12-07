# Troubleshooting

Start with `php artisan promptbot:health` (add `--tenant=slug` to scope to one workspace, `--json` for machine-readable output). It checks, centrally: database, queue depth and failed-job count, scheduler heartbeat freshness, storage writability, and configured mailer. Per tenant: database, `ai:maintain` heartbeat, open AI provider circuit breakers, stuck outbound deliveries, and stuck knowledge-processing jobs. Every value it prints is a count, a status, or a timestamp — safe to paste into a support ticket.

## "A queued job never runs"

Check `DB_QUEUE_CONNECTION=central` is actually set in `.env` and that queue workers were restarted after setting it. Before this session, this variable was unset, which under Stancl's tenancy bootstrapper meant a job dispatched from a tenant request was written into that tenant's own database — invisible to a worker polling centrally. See `docs/QUEUE_ARCHITECTURE.md` for the full explanation. `promptbot:health`'s central `queue` check reports the failed/pending count on the `central` connection specifically; if a job seems to have vanished, check whether it landed in a tenant database's own `jobs` table instead (a leftover from before the fix).

## "A customer reply shows as pending and never delivers"

`promptbot:health --tenant=<slug>` reports `outbound_deliveries.stuck_processing` — a count of deliveries stuck in `processing` past 15 minutes. This resolves automatically every 5 minutes via the `messages:recover-pending` schedule; if the count keeps growing rather than draining, the scheduler itself has likely stopped running (check the central `scheduler` check first). To force recovery immediately:

```bash
php artisan messages:recover-pending --tenant=<slug> --stuck-after=0
```

## "IMAP email isn't arriving"

- Confirm the channel's incoming provider is set to IMAP and both host/port/username/password are saved (the edit form shows a green "Set" badge per field group once they are).
- Confirm the scheduler is running — `email:fetch-imap` runs every 2 minutes via `schedule:run`, not on its own.
- Open the channel's page (Channels → the email channel). It shows when the mailbox was last checked and, if the last check failed, a red "The last mailbox check failed" box with the error. A wrong password or an unreachable host shows up there, not silently. The box clears itself after the next successful check.
- Run `php artisan promptbot:health`. The `imap_mailboxes` row for each workspace lists IMAP channels whose last check failed (by name), and any that have not been checked in the last 15 minutes. That usually means the scheduler has stopped. The error text itself only appears on the channel page, because it can include host names and usernames.
- The poller uses `webklex/php-imap`, a pure-PHP client — it does not need the native `ext-imap` PHP extension, which is commonly missing on shared hosting.

## "A channel's details page says credentials are required, but they're saved"

This was a real bug, fixed this session: `ChannelController::show()` restricted the eager-loaded `credential` relation to a column list that excluded `encrypted_payload`, so `validateConfiguration()` always saw an empty payload. If this recurs after a future change to that controller, check that `credential` is loaded without a column restriction — the model's own `$hidden` on `encrypted_payload` is what actually keeps the secret out of the browser, not the query-level restriction, so restricting columns there was both unnecessary and load-bearing for a bug.

## "An AI provider stopped responding" / "circuit open"

`promptbot:health --tenant=<slug>` reports `ai_provider_circuits.circuits_open` and `.unhealthy`. A circuit opens after repeated consecutive failures (`config('ai.runtime.circuit_failure_threshold')`, default 5) and self-heals after a cooldown (`config('ai.runtime.circuit_cooldown_seconds')`, default 120s) — no manual action needed for a transient outage. For a persistent failure, check the provider's `last_error_code`/`last_error_message` in the workspace's AI Providers screen; the message is always one of `ProviderErrorClassifier`'s safe categories (`authentication_failed`, `rate_limited`, `provider_unavailable`, `timeout`, `connection_failed`, `provider_error`), never a raw provider error that might contain a key.

## "Knowledge processing jobs are stuck"

`promptbot:health` flags jobs in `running`/`retrying` status older than 60 minutes. Recover with:

```bash
php artisan knowledge:release-stale-jobs
```

## "`phpstan analyse` produces no output and exits 1"

A known issue in some local PHP 8.5 ZTS (thread-safe) builds on Windows — confirmed during this session's setup, reproducible even on a single trivial file with no project configuration involved (`phpstan analyse --version` works; `phpstan analyse` on any input does not). Not a PromptBot configuration problem. Run it in CI (`.github/workflows/ci.yml` targets a standard non-ZTS Linux PHP 8.3) or on a different local PHP build instead. `phpstan.neon` documents this and deliberately has no `baseline:` line yet — generating one against a run that could not be confirmed to work would be worse than not having one.

## "Vitest hangs / times out starting a worker"

If `vitest.config.js` is ever changed to merge the project's own `vite.config.js` (for its `laravel-vite-plugin` plugin), Vitest's worker pool hangs indefinitely on both `forks` and `threads` pools. The current config deliberately does **not** import `vite.config.js` — it builds a minimal standalone config with just `@vitejs/plugin-react` and the `@` alias. Keep it that way.

## "`npm run build` fails to resolve `@/...` imports"

The `@` alias is defined explicitly in `vite.config.js`'s `resolve.alias` (added this session — it previously worked via an undocumented mechanism that was not fully understood, so it was made explicit rather than left to depend on it). `jsconfig.json`'s `paths` entry is editor-only (IntelliSense) and has no effect on the actual build; if the two ever disagree, `vite.config.js` is the one that matters.
