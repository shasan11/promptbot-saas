# Queue architecture

## The connection bug this session fixed

Stancl's `DatabaseTenancyBootstrapper` repoints `database.default` at the tenant's own database for the duration of a tenant request (`connectToTenant()` sets `config('database.default') = 'tenant'`; `reconnectToCentral()` sets it back). `config/queue.php`'s database queue connection was left unset (`env('DB_QUEUE_CONNECTION')`, no default), which resolves to *whatever `database.default` currently is* at the moment a job is dispatched or a worker polls.

The consequence: a job dispatched from inside a tenant request was written into **that tenant's own `jobs` table**. A worker (`queue:work database`), which never initializes any tenant before polling, reads with `database.default = central` and never sees the row. The job was not lost loudly — it sat forgotten in the wrong database indefinitely.

**Fix**: `DB_QUEUE_CONNECTION=central` is now set explicitly in both `.env` and `.env.example`, and `config/queue.php`'s default changed from `env('DB_QUEUE_CONNECTION')` (null) to `env('DB_QUEUE_CONNECTION', 'central')` — so a deployment that forgets to set the env var still gets the safe behavior rather than the tenant-dependent one.

**Anyone running an existing PromptBot install must set `DB_QUEUE_CONNECTION=central` and restart queue workers.** Any job already stuck in a tenant database's `jobs` table from before this fix will not be picked up automatically — it needs manual inspection per tenant.

## Central connection, always

Every table a queue worker touches without any tenant initialized — `jobs`, `failed_jobs`, `job_batches` — must live on the connection literally named `central` (`config/database.php`), independent of whatever `database.default` happens to resolve to at the time. `config/queue.php`'s `batching.database` and `failed.database` both use `env('DB_CONNECTION', 'sqlite')`, which is a fixed value read once from the environment (not a runtime `config('database.default')` lookup), so they are safe as long as `DB_CONNECTION` is unset or explicitly `central` — which it is in this install's `.env`.

`promptbot:health` checks this connection explicitly using the **default** connection (not a hardcoded `'central'` string) for exactly the same reason described above — a hardcoded literal breaks portability to any environment where the default resolves differently (this was a real bug caught by the command's own test suite; see `docs/TROUBLESHOOTING.md`).

## Retry timing

`retry_after` for the database queue driver must stay above the longest job's own `$timeout`, with a safety margin — otherwise the driver considers a job "available again" and hands it to a second worker while the first is still legitimately running it.

The longest job in this codebase today is `SyncKnowledgeSourceJob` at `$timeout = 3600`. `DB_QUEUE_RETRY_AFTER=3900` (both the `.env`/`.env.example` value and `config/queue.php`'s code-level default) gives a 300-second margin. **Re-check this value whenever a job's own `$timeout` grows** — nothing enforces the relationship automatically.

| Job | Timeout | Unique-for |
|---|---|---|
| `SyncKnowledgeSourceJob` | 3600s | 7200s |
| `RunEvaluationSuiteJob` | 1800s | — |
| `PurgeKnowledgeResourceJob` | 1800s | — |
| `ReindexKnowledgeBaseJob` | 1800s | 3600s |
| `ProvisionTenantJob` | 1800s | — |
| `EmbedKnowledgeBaseJob` | 900s | 1800s |
| `ProcessKnowledgeDocumentJob` | 900s | — |
| `ProcessContactImportJob` | 900s | — |
| `RunConnectionSyncJob` | 600s | — |
| `GenerateConversationReplyJob` | 180s | — |
| `AutoReplyConversationJob` | 180s | 300s |
| `AnalyzeConversationJob` / `AnalyzeTicketJob` | 180s | — |
| `DiscoverConnectionResourcesJob` / `TestConnectionJob` | 120s | — |

## Tenant-awareness of a queued job's own execution

Separate from *where the `jobs` row is stored* is *which tenant database the job's own business logic should run against* — that is Stancl's `QueueTenancyBootstrapper`, already registered, and does not need the fix above. It stamps the dispatching tenant's ID into the job payload (`getPayload()`) and re-initializes that tenant (`tenancy()->initialize()`) before the job's `handle()` runs, reverting afterward. This mechanism was already correct; it is unrelated to the connection bug, which was purely about where the row lives before a worker ever picks it up.

## Recommended production topology

Development can run one worker covering every queue. Production should split by workload so a slow crawl job cannot starve a customer-facing reply:

```bash
# High priority — customer-facing
php artisan queue:work database --queue=ai-high --tries=3 --timeout=3600

# Default AI work
php artisan queue:work database --queue=ai-default,ai-analysis,ai-evaluation,ai-low --tries=3 --timeout=3600

# Knowledge processing
php artisan queue:work database --queue=knowledge-high,knowledge-processing,knowledge-embedding,knowledge-crawl,knowledge-sync,knowledge-low --tries=3 --timeout=3600

# Connections, provisioning, and everything else
php artisan queue:work database --queue=connections-discovery,connections-sync,connections-health,provisioning,default --tries=3 --timeout=3600
```

`--timeout` on every worker must stay at or below `DB_QUEUE_RETRY_AFTER` (3900s here), for the same reason described above.

## Scheduled maintenance

Three commands depend on `schedule:run` executing every minute (`* * * * * php artisan schedule:run` in cron, or `php artisan schedule:work` in development):

- `ai:maintain` — daily at 03:30. Expires stale AI approvals and purges retained logs per tenant retention policy. **Was implemented but never scheduled before this session** — found via direct inspection of `routes/console.php`.
- `messages:recover-pending` — every 5 minutes. See `docs/OUTBOUND_DELIVERY.md`.
- `email:fetch-imap` — every 2 minutes. Polls IMAP-configured email channels for new mail.

A `promptbot:scheduler:heartbeat` cache key is written on every `schedule:run` tick, which `promptbot:health` reads to answer "is the scheduler actually running" — a dead scheduler simply stops updating anything a check could otherwise find sitting there stale from hours ago.
