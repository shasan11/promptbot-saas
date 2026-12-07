# PromptBot Implementation Plan: Remaining Work

Audit date: 2026-12-07, against `main` at `1fdf885`.
Summary checklist: [INCOMPLETE_FEATURES.md](INCOMPLETE_FEATURES.md).

This document explains, for each unfinished feature: what exists today, what to build, which files to change, and how to tell it is done. Phases are in recommended order; later phases do not depend on earlier ones unless noted under **Depends on**.

---

## Contents

- [How to read this plan](#how-to-read-this-plan)
- [Rules that apply to every task](#rules-that-apply-to-every-task)
- [Phase overview](#phase-overview)
- [Phase 1: Finish in-progress work and quick wins](#phase-1-finish-in-progress-work-and-quick-wins)
- [Phase 2: Real app integrations](#phase-2-real-app-integrations)
- [Phase 3: Online payments](#phase-3-online-payments)
- [Phase 4: Compliance and data governance](#phase-4-compliance-and-data-governance)
- [Phase 5: Customer experience completion](#phase-5-customer-experience-completion)
- [Phase 6: Module management and workforce](#phase-6-module-management-and-workforce)
- [Phase 7: Commercial packaging and release](#phase-7-commercial-packaging-and-release)
- [Phase 8: Later and optional](#phase-8-later-and-optional)
- [Appendix: evidence index](#appendix-evidence-index)

---

## How to read this plan

Each task has:

- **Today:** what the code does now, with a link to where.
- **Build:** the change to make.
- **Files:** where the change goes. "New" marks a file to create.
- **Done when:** the acceptance checks, which should become tests.
- **Size:** a rough estimate for one developer who knows the codebase. S = up to 1 day, M = 2–4 days, L = 1–2 weeks, XL = more than 2 weeks. Treat these as planning guesses, not commitments.

---

## Rules that apply to every task

These follow the conventions already used across the codebase. Every task should keep them.

1. **Tenant isolation.** Tenant data lives only in tenant databases. Scheduled commands loop over active tenants with `tenancy()->initialize($tenant)` and always call `tenancy()->end()` in `finally`, as in [MaintainConnectionsCommand.php](../app/Console/Commands/Connections/MaintainConnectionsCommand.php).
2. **Permissions.** Every new route checks a permission (`$user->can('…')`). New permissions are added to the tenant permission catalog and seeded into default roles through `TenantAuthorizationSeeder`.
3. **Audit.** Every create, update, delete or destructive action writes an audit record (`TenantAuditLogService` for helpdesk modules, `ConnectionAuditService` for Connections).
4. **Public IDs.** URLs use `public_uuid`, never internal integer IDs.
5. **Secrets.** Credentials are stored encrypted (see `CredentialVault`), never logged, and masked in the UI.
6. **Outbound HTTP.** Any request to a URL a tenant controls goes through the existing SSRF protections (`CustomApiSafetyService` / `UrlSafetyGuard`), with redirects checked.
7. **Destructive actions** need an explicit confirmation step in the UI.
8. **Tests.** Each task adds feature tests that provision a tenant, plus unit tests for services. Run `php artisan test` and `npm run build` before merging.

---

## Phase overview

| Phase | Theme | Why it matters | Size | Depends on |
|---|---|---|---|---|
| 1 | In-progress work and quick wins | Settings and options in the UI currently do nothing | M | — |
| 2 | Real app integrations | The UI reports success for actions that never happen | XL | Phase 1 (Connections settings) |
| 3 | Online payments | Customers cannot pay invoices online | L–XL | — |
| 4 | Compliance and data governance | Retention and GDPR requests are recorded but never carried out | L | — |
| 5 | Customer experience completion | CSAT, segments, lists and forms are only half built | L | — |
| 6 | Module management and workforce | Many records can be created but never edited or removed | L | — |
| 7 | Commercial packaging and release | Needed to sell and update safely | L | Phases 1–6 for the release checklist |
| 8 | Later and optional | Extra capabilities | varies | — |

Phases 3, 4, 5 and 6 are independent of each other and can run in parallel if more than one developer is available.

---

## Phase 1: Finish in-progress work and quick wins

**Goal:** every setting and option already shown in the UI does what it says.

> **Status (2026-12-07):** done, except `default_sync_interval` and `request_timeout_seconds`, which moved to Phase 2 (see 2.2). Decisions made while building it:
> - `secret_redaction` is locked on.
> - `ai_tool_mode = approval_required` means "the normal approval rules apply". It does not force approval on every agent action, because that would change behaviour for existing workspaces.
> - `dangerous_action_approval` covers high-risk actions by people and workflows. Critical actions, and high or critical actions requested by AI agents, always need approval.
>
> Two bugs found along the way were fixed: an approved high-risk AI action was sent back to approval instead of running, and ticket AI analysis failed for every new ticket when no AI agent was deployed. See [INCOMPLETE_FEATURES.md](INCOMPLETE_FEATURES.md).

### 1.1 Wire up the 12 unused Connections settings — Size: M

**Today.** [ConnectionSettingsService.php](../app/Services/Connections/ConnectionSettingsService.php) saves 17 settings under the tenant setting key `connections.settings`. Only the 5 retention settings are read (by [ConnectionRetentionService.php](../app/Services/Connections/ConnectionRetentionService.php)). The other 12 are saved and shown on the Settings page but nothing reads them.

**Build.** Inject `ConnectionSettingsService` into each service below and read `current()[...]` at the point of use. Where a per-connection or per-grant value already exists, the setting acts as the **default**, and the more specific value wins.

| Setting | Where to enforce | Behaviour |
|---|---|---|
| `default_sync_interval` | Data source creation in [DataSourceController.php](../app/Http/Controllers/Tenant/Admin/Connections/DataSourceController.php) / [SyncService.php](../app/Services/Connections/SyncService.php) | Pre-fill the schedule of a new data source. `manual` means no automatic sync. Add a scheduled command that starts due syncs if one does not already exist. |
| `max_retry_count` | [RetryPolicyService.php](../app/Services/Connections/RetryPolicyService.php) `shouldRetry()` and [SyncRecoveryService.php](../app/Services/Connections/SyncRecoveryService.php) | Stop retrying once `attempt > max_retry_count`. `0` disables automatic retries. |
| `request_timeout_seconds` | Every connector HTTP call (Phase 2) | Pass as the timeout on the HTTP client. Until Phase 2, store it so connectors can read it. |
| `default_visibility` | Connection creation | New connections get `workspace` or `owner_only` visibility. Listing queries must respect `owner_only`. |
| `ai_tool_mode` | Where connection actions become AI tools (`app/Services/AI`) and [ConnectionActionPolicyService.php](../app/Services/Connections/ConnectionActionPolicyService.php) `authorizeAgent()` | `disabled`: expose no actions to agents. `read_only`: expose only actions with read risk level. `approval_required`: every agent-invoked action goes through approval. |
| `database_read_only_default` | Database data source creation (`DatabaseDataSourceConfig`) | New database sources default to read-only. |
| `dangerous_action_approval` | `ConnectionActionPolicyService::approvalRequired()` | When on, high and critical `ActionRiskLevel` actions always need approval, whatever the grant says. |
| `secret_redaction` | [SecretRedactor.php](../app/Services/Connections/SecretRedactor.php) callers | Keep redaction **always on** for credentials. Use the setting only to control redaction of non-credential values in logs. Note in the UI that credentials are always redacted. |
| `webhook_signature_required` | [WebhookSecurityService.php](../app/Services/Connections/WebhookSecurityService.php) `validate()` | When on, reject inbound webhooks with no signature, even if the endpoint has no secret configured. |
| `logging_level` | [ConnectionAuditService.php](../app/Services/Connections/ConnectionAuditService.php) `record()` | `minimal`: only warnings and errors. `standard`: current behaviour. `verbose`: also record request and response summaries (still redacted). |
| `provider_quota_warning_percent` | [ProviderRateLimitService.php](../app/Services/Connections/ProviderRateLimitService.php) `record()` | When remaining quota falls below the threshold, record a warning log and notify connection managers once per window. |
| `action_rate_limit_per_hour` | [ConnectionActionExecutionService.php](../app/Services/Connections/ConnectionActionExecutionService.php) | Workspace-wide limit using a tenant-scoped `RateLimiter` key. The per-grant `rate_limit_per_hour` (in [PermissionController.php](../app/Http/Controllers/Tenant/Admin/Connections/PermissionController.php)) applies as well; the stricter limit wins. |

**Done when:**
- Each setting has a test that changes the value and observes the different behaviour.
- The Settings page shows a short description of what each setting affects.

### 1.2 Send the two missing outbound webhook events — Size: S

**Today.** [GovernanceController.php](../app/Http/Controllers/Tenant/Admin/Governance/GovernanceController.php) lets a webhook subscribe to `ticket.updated` and `csat.received`, but only `conversation.created`, `message.received`, `message.sent` and `ticket.created` are ever recorded through `OutboundWebhookService`.

**Build.**
- `ticket.updated`: call `$this->webhooks->record('ticket.updated', $ticket, [...])` at the end of `update()` in [TicketController.php](../app/Http/Controllers/Tenant/Admin/Ticket/TicketController.php), after the transaction commits. Include the changed field names (compare the `$old` array already captured there).
- `csat.received`: record it in `csat()` in [PublicSupportController.php](../app/Http/Controllers/Tenant/PublicSupportController.php) after the response is saved. See also 5.1, which reworks this method.
- Any other place that changes a ticket (automation, bulk actions, API) should send the same event. Search for `->update(` on `Ticket` models.

**Done when:** a webhook subscribed to each event receives exactly one delivery per change, signed like the existing events.

### 1.3 Show IMAP errors — Size: S

**Today.** `email_channel_settings.imap_last_error` is written by [FetchImapEmailCommand.php](../app/Console/Commands/Inbox/FetchImapEmailCommand.php) and cleared by [ImapMailboxService.php](../app/Services/Channels/ImapMailboxService.php), but no screen shows it.

**Build.**
- Pass `imap_last_error` and `imap_last_synced_at` to the channel page (`Tenant/Admin/Channels/Show.jsx`) and show an error banner when set.
- Add an IMAP section to `promptbot:health` ([PromptbotHealthCommand.php](../app/Console/Commands/PromptbotHealthCommand.php)) listing channels with errors or no sync in the last 15 minutes.
- Update [TROUBLESHOOTING.md](TROUBLESHOOTING.md), which says the error is "surfaced nowhere in the UI yet".

**Done when:** a channel with a wrong IMAP password shows the error on its page and in `promptbot:health`.

### 1.4 Documentation fixes — Size: S

- [KNOWLEDGE_BASE.md](KNOWLEDGE_BASE.md): replace "future Agents module" with how AI Agents use `AgentKnowledgeRetrievalService` today.
- [RELEASE_CHECKLIST.md](RELEASE_CHECKLIST.md): replace the last item ("No AI support feature … is enabled") with: "AI features are off unless a provider is configured, and autonomous sending is off by default at every layer."

---

## Phase 2: Real app integrations

**Goal:** Connections talks to real providers instead of a simulated connector.
**Depends on:** 1.1 (timeouts, retries, rate limits and AI tool mode are read by the connectors).

> **Status (2026-12-07):** 2.1–2.4 are built, including all eight connectors. What is left is the manual check of each connector against a real sandbox account. The "Today" notes below describe the code before this work. Decisions made while building it:
> - **Synced content into knowledge.** Content connectors return `documents` (and `deleted_external_ids`) from `sync()`; `ConnectionKnowledgeIngestionService` puts them in the knowledge base set on the data source, one "Integration" knowledge source per data source, and runs the normal document pipeline. Unchanged text is skipped; deleted items stop being retrievable.
> - **Data sources from resources.** "Use as data source" on a discovered resource marks it selected, gives the workspace view and sync permission if nobody has set permissions, and creates the data source.
> - **Drive** lists the folder on every sync and re-reads only changed files, instead of using change tokens. **Slack** message sync is in, as one document per channel per day. **HubSpot** CRM records are not put into knowledge bases.
> - **Provider actions** are registered on discovery, switched off for agents and workflows. Actions that write (create issue, send message, update contact) start with approval required, and GitHub and Slack actions only reach repositories and channels discovered on the connection.
> - **Simulated connector.** `CONNECTIONS_FAKE_CONNECTOR` = `off` (default), `fallback` (only for apps with no connector, for demo sites) or `always` (tests). Local development that relied on the old sample behaviour needs `fallback`.
> - **Sample connections.** Seeded only when `CONNECTIONS_SEED_SAMPLES` is on; it defaults to `DEMO_MODE`.
> - **Connector map.** `config('connections.connectors')`, keyed by integration key, so every workspace gets a new connector without reseeding. A `connector_class` on the integration row still wins.
> - **OAuth redirect URI.** One for all workspaces, `APP_URL/connections/oauth/callback` on the platform domain, because providers only accept exact redirect URIs and each workspace has its own domain. The state is `{workspace id}.{random}`. The callback opens that workspace, uses up the state, exchanges the code, and sends the browser back with `?oauth=connected` or `?oauth=failed&reason=…`. Error details go on the connection and its log, never in the URL. APP_URL's host must be one of `CENTRAL_DOMAINS`, or the callback answers 404.
> - **OAuth apps.** Platform first (Admin > Settings > Connection OAuth apps), with an optional per-workspace override in Connection settings. Provider endpoints live in `config('connections.oauth_providers')` rather than the seeder.
> - **OAuth sign-in starts from a saved connection** ("Sign in with …" / "Reconnect account" on the connection page), so the tokens always have a connection to belong to.
> - **MCP.** Calls go through the shared HTTP base instead of Neuron's MCP transports, which use their own HTTP client and would bypass the SSRF and redirect rules. Only the Streamable HTTP transport is supported.
> - **PostgreSQL.** Tested with a fake client, because `pdo_pgsql` is not installed on the development machine. The SSH key option was removed: there is no tunnel support.
> - **Setup forms.** Each app's settings and each sign-in method's credential fields come from `ConnectionFormSchema`, which the "Add connection" form renders and the server checks (including SSRF checks on URLs and database hosts).

**Today.**
- All 8 integrations in [ConnectionIntegrationSeeder.php](../database/seeders/ConnectionIntegrationSeeder.php) have `connector_class => null`.
- [ConnectorManager.php](../app/Services/Connections/ConnectorManager.php) then returns [FakeConnector.php](../app/Services/Connections/FakeConnector.php), which always passes tests, returns hardcoded resources, reports the same sync counts (24 / 3 / 7) every time, and returns `fake_…` action results.
- The OAuth callback in [OAuthAuthorizationController.php](../app/Http/Controllers/Tenant/Admin/Connections/OAuthAuthorizationController.php) verifies the `state` value and stops. It never reads `code` and never requests tokens.
- The module makes no outbound HTTP, database or MCP calls.

What already exists and should be reused: [OAuthStateService.php](../app/Services/Connections/OAuthStateService.php) (state and scope policy), [CredentialVault.php](../app/Services/Connections/CredentialVault.php) (encrypted storage, rotate, revoke), [RetryPolicyService.php](../app/Services/Connections/RetryPolicyService.php), [ProviderRateLimitService.php](../app/Services/Connections/ProviderRateLimitService.php), [ConnectionCircuitBreakerService.php](../app/Services/Connections/ConnectionCircuitBreakerService.php), [IdempotencyService.php](../app/Services/Connections/IdempotencyService.php), [CustomApiSafetyService.php](../app/Services/Connections/CustomApiSafetyService.php), [DatabaseSafetyService.php](../app/Services/Connections/DatabaseSafetyService.php), [McpSafetyService.php](../app/Services/Connections/McpSafetyService.php) and [ConnectionActionInputValidator.php](../app/Services/Connections/ConnectionActionInputValidator.php).

### 2.1 Stop reporting fake success — Size: S (do this first)

**Build.**
- In `ConnectorManager::for()`, when there is no valid `connector_class`, return an `UnavailableConnector` that fails every call with a clear "This integration is not available yet" message. Use `FakeConnector` only when the app is running tests, or bind it explicitly in tests.
- Mark integrations without a connector as `status = 'coming_soon'` in the seeder and show them as unavailable in the App catalog, so users cannot connect them.

**Done when:** in a non-test environment, no screen can show a successful test, sync or action from `FakeConnector`.

### 2.2 Shared connector base and HTTP client — Size: M

**Build.**
- New `app/Services/Connections/Connectors/AbstractHttpConnector.php` that every HTTP connector extends. It should:
  - build a Laravel `Http` client with the timeout from `request_timeout_seconds`;
  - pass every URL through `CustomApiSafetyService` (SSRF protection, redirects checked);
  - add auth headers from the decrypted credential;
  - record provider rate-limit headers with `ProviderRateLimitService::record()` and respect `activeBackoff()`;
  - classify failures with `RetryPolicyService::classify()` and check `ConnectionCircuitBreakerService` before each call;
  - log a redacted request/response summary through `ConnectionAuditService`.
- Extend `ConnectorInterface` (or add a second interface) with `refreshCredentials(Connection $connection): void`, so OAuth tokens can be refreshed in one place.
- Moved here from 1.1: the two settings that need live connectors.
  - `request_timeout_seconds`: read with `ConnectionSettingsService::value('request_timeout_seconds')`.
  - `default_sync_interval`: give new data sources this schedule when they are created, and add a scheduled command that starts syncs that are due. `manual` means no automatic sync.
  - Once both work, remove them from `ConnectionSettingsService::PENDING_LIVE_CONNECTORS` so the Settings page stops saying "Takes effect once live connectors are available."

**Done when:** a unit test using `Http::fake()` covers timeouts, a 429 with `Retry-After`, an open circuit breaker and a redirect to a private IP being blocked.

### 2.3 OAuth token exchange and refresh — Size: M

**Build.**
- In `callback()`: require `code`, POST it to the provider's token URL with the client ID and secret, and store `access_token`, `refresh_token`, `expires_at` and granted scopes with `CredentialVault::store()` / `rotate()`. Set the connection status to connected and run a connection test.
- Add per-integration OAuth settings to `credential_schema` in the seeder: `authorize_url`, `token_url`, PKCE support, and where the client ID and secret come from (platform-level settings for the platform's own OAuth apps).
- Refresh: before each call in `AbstractHttpConnector`, refresh the token if it expires within 5 minutes. Use a cache lock per connection so two workers do not refresh at the same time. On `invalid_grant`, set the connection status to `authentication_required` and notify its owner.
- Compare granted scopes with requested scopes and show the user when the provider granted fewer.

**Done when:** tests with `Http::fake()` cover a successful exchange, a provider error, an expired token being refreshed, and a revoked refresh token moving the connection to `authentication_required`.

### 2.4 Connectors, in suggested order

Each connector implements `testConnection`, `discoverResources`, `sync` and `executeAction`, and sets its class in the seeder. Sync should be incremental where the provider supports it, using `cursor_after` (already stored on `SyncRun`).

| # | Integration | Auth | Notes | Size |
|---|---|---|---|---|
| a | Custom REST API | API key, bearer, basic | Generic: endpoints and actions defined by the tenant. Validate inputs with `ConnectionActionInputValidator`. Unlocks many use cases with no provider-specific code. | M |
| b | MCP Server | Bearer, none | Use Neuron AI's MCP connector (streamable HTTP / SSE transports). `discoverResources` lists tools and resources; `executeAction` calls a tool. Respect `McpSafetyService` and `ai_tool_mode`. | M |
| c | PostgreSQL | Database credentials | Read-only connection, statement timeout, row limit, allow-listed schemas through `DatabaseSafetyService`. Discover tables; sync selected tables into data sources. Requires the `pdo_pgsql` PHP extension; document this. | M |
| d | Google Drive | OAuth 2 | Discover folders; sync file metadata and content into the knowledge pipeline (export Docs and Sheets to text). Use Drive's change tokens for incremental sync. | L |
| e | Notion | OAuth 2 | Discover pages and databases; sync page content as blocks converted to text. | M |
| f | HubSpot | OAuth 2, API key | Discover CRM objects; sync contacts and companies; actions like "create note" or "update contact". | M |
| g | Slack | OAuth 2 | Discover channels; actions like "post message". Treat message sync as optional because of volume. | M |
| h | GitHub | OAuth 2, API key | Discover repositories; sync Markdown docs into knowledge; actions like "create issue". | M |

**Done when** (for each connector):
- Tests use `Http::fake()` (or a test container for PostgreSQL) to cover test, discover, sync and at least one action.
- A manual check against a real sandbox account is recorded in the pull request.
- `FakeConnector` is no longer used for that integration outside tests.

---

## Phase 3: Online payments

**Goal:** customers can pay invoices online and invoices are marked paid automatically.

> **Status (2026-12-07):** 3.1 and 3.2 are done for all four providers, plus failed-payment retry and the gateway list from 3.3. Left: saved payment methods, automatic renewal charging, provider refunds, and a sandbox run per provider. The "Today" notes below describe the code before this work. Decisions made while building it:
> - **One credential set** (the default gateway's), reusing the existing fields: public key = PayPal client ID or eSewa product code; secret key; webhook secret = Stripe `whsec_…` or PayPal webhook ID. A new **Gateway mode** setting picks sandbox or live endpoints.
> - **Return pages confirm too.** Every gateway has `confirm()`, a server-to-server check (Stripe session, PayPal capture, Khalti lookup, eSewa status API), used on the customer's return and by `billing:reconcile-payments`. Webhooks are still verified and used where the provider has them. Nothing from the return URL is trusted.
> - **One record per payment.** Every confirmation becomes a normalized event with ID `{reference}:{status}` and a canonical payload, so the same result from the webhook, the return page and reconciliation is stored once.
> - **The `X-PromptBot-Signature` format was removed**: no provider sends it, and the webhook secret field now holds provider-specific values.

**Today.**
- Stripe, PayPal, Khalti and eSewa can be chosen as the default gateway in [SettingsController.php](../app/Http/Controllers/Admin/SettingsController.php), with public key, secret key and webhook secret fields.
- Portal "Pay" (`portal.billing.invoices.pay`, see [routes/portal.php](../routes/portal.php)) calls [PaymentAttemptService.php](../app/Services/Platform/PaymentAttemptService.php), which only creates a `requires_action` row with the text "Continue in the configured payment provider checkout". No checkout session or redirect is created.
- `/billing/webhooks/{provider}` accepts only PromptBot's own normalized JSON with an `X-PromptBot-Signature` HMAC ([PaymentWebhookService.php](../app/Services/Platform/PaymentWebhookService.php), [BILLING_ARCHITECTURE.md](BILLING_ARCHITECTURE.md)). No provider sends that format natively.
- What already works and should be kept: idempotent payment attempts, idempotent webhook events (`payment_webhook_events`), amount and currency checks against the invoice, invoice status recalculation, and refunds.

### 3.1 Gateway adapter layer — Size: M

**Build.**
- New `app/Contracts/Billing/PaymentGateway.php` with:
  - `createCheckout(PaymentAttempt $attempt): CheckoutResult` (redirect URL or client secret);
  - `verifyWebhook(Request $request): bool` (the provider's own signature check);
  - `normalizeEvent(Request $request): ?array` (returns the existing normalized shape: `id`, `type`, `invoice_number`, `payment_reference`, `status`, `amount`, `currency`, `failure_reason`);
  - `refund(Payment $payment, float $amount): RefundResult` (optional at first).
- New `PaymentGatewayManager` that picks the adapter from `payment.default_gateway`.
- `PaymentAttemptService` calls `createCheckout()` and stores the provider session ID and redirect URL on the attempt. The portal redirects the customer there.
- The webhook controller uses `verifyWebhook()` and `normalizeEvent()`, then passes the result into the existing `PaymentWebhookService::handle()` logic so idempotency and invoice rules stay in one place.
- Add success and cancel return pages in the portal. They show status only; the webhook remains the source of truth for marking an invoice paid.

### 3.2 Providers

| Provider | Checkout | Webhook verification | Size |
|---|---|---|---|
| Stripe | Checkout Session (hosted) | `Stripe-Signature` header with the endpoint secret | M |
| PayPal | Orders API v2 (create and capture) | PayPal webhook signature verification API | M |
| Khalti | ePayment initiate and lookup | Server-side lookup by `pidx` (Khalti uses lookup rather than a signed webhook) | M |
| eSewa | ePay v2 form post | HMAC-SHA256 signature on the response, then the status-check API | M |

For Khalti and eSewa, the return URL handler must confirm the payment with the provider's server-side lookup before marking anything paid. Never trust query parameters from the browser.

### 3.3 Related work — Size: M

- Hide gateways in the settings dropdown that have no adapter.
- Saved payment methods ([PaymentMethods.jsx](../resources/js/Pages/Portal/Billing/PaymentMethods.jsx)): create them through the provider (for example, Stripe SetupIntent) instead of accepting a client token with no provider call. Only providers that support saved methods show this page.
- Failed-payment retry (`portal.billing.payments.retry`): create a new checkout, or charge the saved default method.
- Optional: automatic charging of renewal invoices from `subscriptions:process-lifecycle` for providers with saved methods.

**Done when:**
- For each provider, an invoice can be paid end to end in sandbox mode and becomes `paid` only after the verified webhook or lookup.
- A replayed webhook does not create a second payment.
- A webhook with a bad signature is rejected and logged.
- An amount or currency mismatch is rejected (this logic already exists; keep its tests passing).

---

## Phase 4: Compliance and data governance

**Goal:** retention policies and privacy requests actually take effect.

> **Status (2026-12-07):** 4.1 and 4.2 are done, except the optional customer-portal request form. Tested in `tests/Feature/Tenant/Governance/GovernanceEnforcementTest.php`. The "Today" notes below describe the code before this work. Decisions made while building it:
> - Retention runs from `governance:apply-retention` daily at 04:00 (`--tenant=` and `--dry-run` are available). The same run deletes privacy exports that have expired.
> - Messages and attachments are only touched in **closed or resolved** conversations, whatever their age. Deleting a message also deletes its files.
> - Webhook deliveries still `pending` are never touched, because they are still being retried.
> - Anonymizing skips rows that are already anonymized, so a daily run does not recount the same rows. Each policy shows when it last ran and how many rows it changed.
> - The **Dry run** button counts rows with the same queries the real run uses, and changes nothing.
> - **Anonymize** and **delete** requests differ:
>   - Both clear the contact's profile (renamed "Anonymized contact"), contact points, custom fields, list memberships, tags, portal tokens, chat visitors, activity, form submission payloads and CSAT comments.
>   - **Delete** also replaces every message in their conversations with "[removed]", deletes the attachment files, clears ticket descriptions and metadata, and soft-deletes the contact.
>   - Ticket and conversation rows are kept, so reports still count them.
> - Approving an anonymize or delete request requires typing `ERASE`. Requests run on the queue (`ProcessPrivacyRequestJob`). A failure marks the request `failed`, with a general reason in the UI and the details only in the application log.
> - Exports are ZIP files in the workspace's private storage, kept for 7 days. They are downloaded through a 30-minute signed link that also requires `privacy.manage`. Internal notes and internal ticket comments are left out.
> - Audit entries name the request by its UUID and record only counts, never the contact's data.

### 4.1 Enforce data retention policies — Size: M

**Today.** `saveRetention()` in [GovernanceController.php](../app/Http/Controllers/Tenant/Admin/Governance/GovernanceController.php) writes to `data_retention_policies` (`resource_type`, `retain_days` ≥ 30, `action` = delete or anonymize, `active`). Nothing reads this table.

**Build.**
- New `app/Services/Governance/DataRetentionService.php` with one handler per `resource_type`:

| `resource_type` | Delete | Anonymize |
|---|---|---|
| `messages` | Delete message rows older than the cutoff in closed or resolved conversations only | Replace the body with "[removed]" and clear sender details |
| `attachments` | Delete files from private storage, then the rows | Same as delete (files cannot be meaningfully anonymized) |
| `api_logs` | Delete `api_request_logs` rows | Clear IP address and user agent |
| `webhook_logs` | Delete `outbound_webhook_deliveries` rows | Clear request and response bodies |
| `audit_logs` | Delete tenant audit rows | Clear IP address and user agent, keep the action record |

- Work in chunks (for example, 500 rows at a time) to avoid long locks.
- New command `governance:apply-retention`, looping over active tenants like `connections:maintain`, scheduled daily in [routes/console.php](../routes/console.php) (for example, 04:00).
- Write one audit entry per tenant run with the counts.
- Add a **dry run** button on the Developer page that shows how many records each policy would affect.

**Done when:** tests create old and new records for each resource type and confirm only the old ones are deleted or anonymized, and inactive policies change nothing.

### 4.2 Process privacy requests (GDPR) — Size: L

**Today.** `createPrivacy()` inserts a `privacy_requests` row (`contact_id`, `type`, `status = pending`). Nothing processes it, and its status never changes.

**Build.**
- New `app/Services/Governance/PrivacyRequestService.php` and a queued job `ProcessPrivacyRequestJob`.
- **Export:** collect the contact's profile, custom fields, companies, conversations and messages, tickets, form submissions, CSAT responses and attachments into a ZIP containing JSON and the attachment files. Store it privately and offer it through a signed, expiring download link (the knowledge module's signed downloads are a pattern to follow).
- **Erasure:** in one transaction per area, anonymize the contact (name, email, phone, address, custom fields), redact message bodies they wrote, delete their attachments, and remove them from lists. Keep ticket and conversation records with anonymized references so reports stay correct.
- **Status flow:** `pending` → `processing` → `completed` or `rejected`, with `handled_by`, `completed_at` and `notes` set. Add approve and reject actions in the UI; erasure requires typing a confirmation.
- Audit every step. Log the request ID, never the personal data.
- Optional: allow customers to submit requests from the customer portal.

**Done when:** an export produces a downloadable bundle containing all the contact's data, an erasure leaves no personal data for that contact while reports still count their tickets, and both are audited.

---

## Phase 5: Customer experience completion

**Goal:** CSAT, segments, lists and forms work as features, not just stored records.

> **Status (2026-12-07):** Implemented all four items. Verified by [CSAT](../tests/Feature/Tenant/Experience/CsatExperienceTest.php), [segments, contact lists and forms](../tests/Feature/Tenant/Experience/CustomerExperienceTest.php), and the production frontend build. The “Today” notes below describe the code before this work.
>
> - CSAT sends the first eligible active survey on resolution. Survey editors can enable individual channels and set a delay in minutes. Links use public UUIDs and expire seven days after generation. The tenant records one invitation and accepts one response per resource. Web chat uses the ticket's linked conversation so the survey reaches the right visitor session.
> - Signed survey responses contribute to reporting. Bot performance combines them with widget ratings on a five-point scale.
> - Segments support nested all/any rules, contact fields, tags and custom fields. Results, exports, automation and routing use live membership. The dashboard count refreshes on save and at 04:30 through `customers:refresh-segments`, which accepts `--tenant=`.
> - Adding a segment to a list copies its current matches. List CSV uploads use the contact import queue and show their results in import history. Individual and bulk removals require confirmation.
> - Forms match an existing contact by mapped email, or by phone when email is absent. Submissions without a mapped identity create a separate contact. Each submission creates a ticket in the selected team or uses normal ticket routing when a team is absent. Attachments stay in tenant-private storage and are included in privacy exports and erasure.
> - Tenant support forms and central website forms keep their existing URLs. The central submission route matches only configured central domains.

- [x] 5.1 Send and collect CSAT surveys
- [x] 5.2 Resolve segments to contacts and use them in automation and routing
- [x] 5.3 Manage, import and export contact list members
- [x] 5.4 Edit public forms and map submissions to contacts and tickets

### 5.1 CSAT surveys sent and collected — Size: M

**Today.**
- Surveys can be created ([ExperienceController.php](../app/Http/Controllers/Tenant/Admin/Experience/ExperienceController.php)), and `csat_surveys` has `question`, `resource_type` (default `conversation`) and `scale`.
- A signed public route exists: `POST /csat/{survey}/{resourceType}/{resourceId}` (`tenant.csat.submit`).
- Nothing ever generates a signed link for that route, so no customer can reach it.
- Issues in `csat()` in [PublicSupportController.php](../app/Http/Controllers/Tenant/PublicSupportController.php):
  - It does not check that the conversation or ticket exists.
  - It never sets `contact_id`.
  - It uses a hash of the full URL as `response_token_hash`, which has a unique index, so a second submission from the same link raises a database error (HTTP 500) instead of a friendly "already answered" message.
  - There is no GET page to show the survey; only the POST exists.

**Build.**
- New `app/Services/Experience/CsatService.php` with `sendFor(Conversation|Ticket $resource)`:
  - pick the active survey for that resource type;
  - create a `URL::temporarySignedRoute()` link that expires in, for example, 7 days;
  - send it through the resource's own channel (email or chat) using `OutboundDeliveryService`, so delivery retries apply.
- Call it when a conversation is resolved ([ConversationController.php](../app/Http/Controllers/Tenant/Admin/Inbox/ConversationController.php), next to `fulfillResolution`) and when a ticket moves to a `resolved` status ([TicketController.php](../app/Http/Controllers/Tenant/Admin/Ticket/TicketController.php)). Do not send twice for the same resource.
- Add a public GET page that shows the question and rating scale; the existing POST receives the answer.
- Fix `csat()`: check that the resource exists, set `contact_id`, and return "Thanks, you've already answered" instead of an error on a repeat submission.
- Add survey settings: on or off per channel, delay before sending, and an edit page (see 6.1).
- Send `csat.received` (task 1.2).

**Done when:** resolving a conversation sends one survey link, the customer can open it and answer once, a second answer shows a friendly message, and the response appears in reporting and bot performance.

### 5.2 Segments that resolve to contacts — Size: M

**Today.** `storeSegment()` saves a single rule (`field` in status, preferred_language, country, company_id; `operator` in equals, not_equals, contains) into `contact_segments.conditions`. Nothing evaluates it, and `cached_count` stays 0.

**Build.**
- New `app/Services/Customer/SegmentEvaluator.php` that turns `conditions` into an Eloquent query on `Contact` (`and`/`or` groups, several rules, and custom fields and tags as well as the current fields).
- Segment detail page: matching contacts, paginated, with CSV export.
- Recalculate `cached_count` on save and nightly.
- Allow segments as a condition in automation and routing rules (`ConditionEvaluator`).
- UI: a rule builder that adds several rules, replacing the single-rule form.

**Done when:** a segment shows exactly the contacts its rules match, the count is correct, and it can be used in an automation condition.

### 5.3 Contact lists with members — Size: S–M

**Today.** Lists can be created, but nothing writes to `contact_list_members`, so lists are always empty.

**Build.**
- Add and remove contacts from the contact page and with bulk actions on the contacts table.
- Import members from CSV (reuse the contact import job's parsing) and "add all contacts in segment X".
- List detail page with members and export.

**Done when:** contacts can be added to and removed from a list one at a time, in bulk and from a segment, and the list page shows them.

### 5.4 Form field editor — Size: M

**Today.** `storeForm()` creates a form with fixed default fields in `support_form_fields`. There is no way to change the fields. Public rendering and submission already work (`tenant.forms.show` / `tenant.forms.submit`).

**Build.**
- A form edit page: add, remove and reorder fields; set label, type (text, textarea, email, select, checkbox, date, file), required, options and help text.
- Map fields to contact or ticket fields (email → contact email, subject → ticket subject) so submissions create or update the right records.
- Settings: success message, which team or queue receives submissions, and on/off.
- Submission list per form.

**Done when:** an admin can build a form with custom fields, the public form shows them with validation, and a submission creates a ticket with the mapped values.

---

## Phase 6: Module management and workforce

**Goal:** everything that can be created can also be edited, paused and deleted, and workforce data affects who gets work.

> **Status (2026-12-07):** Implemented 6.1–6.3. The “Today” notes below describe the code before this work.
>
> - Routing now records the queue on the conversation or ticket. The delete guard also checks open team assignments without a queue ID because older assignments only stored the team. Reassignment moves open work to an active queue and clears the assignee. SLA reassignment preserves existing deadlines and evaluation settings.
> - SLA policy edits change new SLA instances. Existing instances retain their deadlines, pause statuses and approaching threshold. Removing a policy after open work has been moved preserves historical SLA instances.
> - Deleting a form with submissions pauses it unless permanent deletion is explicitly selected. Confirmed deletion removes its submissions and private uploads. Editing a scorecard creates a new version and keeps the original available to reviews that reference it.
> - Webhook test events share the regular delivery queue and signing path. Delivery checks public HTTPS addresses, pins the validated DNS address and rejects redirects. Secret rotation shows the new secret on the next page load.
> - Shift routing is off by default. When enabled, both queue routing and explicit assignment rules check shift coverage and approved leave using the shift's local date. Copy-week keeps local shift times. Approving leave can cancel overlapping shifts, and either decision notifies the requester in-app.
> - Saved report emails are due at 08:00 in the workspace timezone, with Monday as the weekly send day. Recipients are tracked individually for each period to support retries. Saved filters can use fixed dates or a rolling date window.

- [x] 6.1 Manage Operations, Experience, Quality, Developer and Automation records
- [x] 6.2 Use shifts and leave in routing, and manage time off and coaching
- [x] 6.3 Save report views and schedule CSV email delivery

### 6.1 Edit, pause and delete for create-only modules — Size: L in total

**Today.** [routes/tenant.php](../routes/tenant.php) has only `store` routes for these modules. The one exception is `automation.rules.toggle`.

**Build.** For each module, add `update` (PUT), `destroy` (DELETE) and, where it makes sense, `toggle` (PUT) routes, with validation, permission checks, audit entries, and edit and delete actions in the UI. Deletion needs a confirmation and must handle records still in use.

| Module | Records | Points to handle | Size |
|---|---|---|---|
| Operations | queues, routing rules, SLA policies, escalations | Do not delete a queue or SLA policy that open conversations or tickets still use; offer to reassign them or pause instead. Editing an SLA policy affects only new targets. | M |
| Experience | segments, lists, forms, CSAT surveys | A form with submissions is paused, not deleted, unless the user confirms. | M |
| Quality | scorecards, reviews | Editing a scorecard creates a new version so existing reviews keep their original criteria. | S–M |
| Workforce | shifts | Covered with 6.2. | S |
| Developer | outbound webhooks | Edit URL and events, pause, delete, rotate the secret (show it once), and a "send test event" button. | S–M |
| Automation | rules | Edit conditions and actions, and delete. Currently only on/off. | S–M |

Consider moving the long one-line controllers (`QualityWorkforceController`, `ExperienceController`, `OperationsController`) to one controller per resource with Form Request classes as this is done. That makes them much easier to extend and review.

**Done when:** every record type in the table can be edited, paused where relevant and deleted from the UI, with permission and audit tests.

### 6.2 Workforce: shifts, time off and coaching — Size: M

**Today.**
- Shifts are saved in `workforce_shifts` but [RoutingService.php](../app/Services/Operations/RoutingService.php) only looks at presence (`online` / `away`).
- Time-off requests are saved as `pending` and cannot be approved or rejected (`reviewed_by` and `reviewed_at` are never set).
- Coaching sessions are listed but cannot be created.

**Build.**
- **Shifts in routing:** an optional setting "only assign to agents on shift". When on, `RoutingService` filters to agents with a shift covering now (in the shift's timezone) and no approved time off today. Edit, cancel and copy-week actions for shifts.
- **Time off:** approve and reject actions for users with `workforce.manage`; notify the requester; show approved time off on the schedule; ask whether to cancel overlapping shifts.
- **Coaching:** create sessions from a QA review (prefilling `qa_review_id` and the agent), with action items and a "completed" action.

**Done when:** with the setting on, routing never assigns work to an agent who is off shift or on approved leave, and time off and coaching each have a full workflow.

### 6.3 Saved reports — Size: S–M

**Today.** The `saved_reports` table (filters, columns, `schedule`, `recipients`) is never used.

**Build.** "Save this view" on the Reports page, plus a scheduled email of the report as CSV to the recipients (daily or weekly).

---

## Phase 7: Commercial packaging and release

**Goal:** safe to sell, demo and update.
**Depends on:** the release checklist (7.5) assumes Phases 1–6 are done or explicitly deferred.

### 7.1 Updater — Size: L

**Today.** `promptbot:update` ([UpdatePromptBotCommand.php](../app/Console/Commands/Commercial/UpdatePromptBotCommand.php)) requires `--confirm`, enables maintenance mode, runs central and tenant migrations, reseeds tenant permissions, rebuilds caches and records the version. It does not change application files and has no rollback.

**Build.**
- **Pre-flight checks:** PHP version and extensions for the new release, free disk space, write permissions, queue workers stopped or drained.
- **Backup step:** dump the central database and every tenant database (reuse `TenantBackupCommand`), and archive the code and `.env`; refuse to continue if any backup fails.
- **Apply:** install an uploaded or downloaded release package (verified with a checksum or signature), keeping `.env`, `storage/` and uploads.
- **Rollback:** if a migration fails, restore the previous code and the database dumps, and report which tenant failed. At minimum, document manual rollback in [UPGRADING_TENANTS.md](UPGRADING_TENANTS.md).
- Superadmin page showing the current version, last update result and per-tenant migration status.

**Done when:** an update from the previous release succeeds on a copy of production, and a deliberately failing migration triggers a working rollback.

### 7.2 Demo mode guard — Size: M

**Today.** `DEMO_MODE` (in [config/promptbot.php](../config/promptbot.php)) only enables the `demo:reset` command.

**Build.**
- Middleware active when `DEMO_MODE` is on and the tenant is in `demo_tenant_ids`. It blocks:
  - deleting users, workspaces and connections;
  - changing passwords, emails and 2FA for seeded accounts;
  - editing SMTP, payment, AI provider and channel credentials (show masked fake values);
  - creating API keys and outbound webhooks to external URLs;
  - sending real email or messages (use the log mailer, and mark channels as demo).
- A visible "Demo mode — changes are reset every N hours" banner.

**Done when:** in demo mode, each blocked action returns a clear message and no real secret is visible anywhere.

### 7.3 Scheduled demo reset — Size: S

Schedule `demo:reset` for each allow-listed tenant (for example, every 6 hours) in [routes/console.php](../routes/console.php), only when `DEMO_MODE` is on. Document it in [CODECANYON_BUYER_GUIDE.md](CODECANYON_BUYER_GUIDE.md).

### 7.4 Fuller tenant REST API — Size: M–L

**Today.** [routes/tenant-api.php](../routes/tenant-api.php) has list-only endpoints for contacts, conversations and tickets (plus connection usage and AI agents), protected by `developer.key:<scope>` and `throttle:120,1`.

**Build.**
- Single-record endpoints (`GET /v1/contacts/{uuid}` and so on).
- Create and update for contacts, tickets and conversation replies, with new `*.write` scopes.
- `Idempotency-Key` header support on POST.
- Filters, cursor pagination and consistent error format.
- OpenAPI document and a short API page in the docs.

**Done when:** an external system can create a contact, open a ticket and reply to a conversation using a scoped key, and the OpenAPI document matches the routes.

### 7.5 Release checklist — Size: M

Work through every item in [RELEASE_CHECKLIST.md](RELEASE_CHECKLIST.md) (all are unchecked today), after the 1.4 rewrite. Record the results (test run, build output, migration test on MySQL and MariaDB, installer lock check, package contents) in the release notes.

---

## Phase 8: Later and optional

### 8.1 Voice channel — Size: XL (or S to hide it)

**Today.** `voice` is in `Channel::TYPES` but uses `UnavailableChannelAdapter` in [ChannelManager.php](../app/Services/Channels/ChannelManager.php).

**Options.**
- **Hide it** (S): remove `voice` from the channel types shown in the UI until it is built.
- **Build it** (XL): a Twilio Voice adapter with inbound call webhooks, voicemail recording attached to a conversation, optional transcription, and call logs. A live calling interface for agents is a much larger project.

### 8.2 OCR for scanned PDFs — Size: M

**Today.** `knowledge.extraction.ocr` settings exist, but the only provider is `NullOcrProvider` ([KnowledgeServiceProvider.php](../app/Providers/KnowledgeServiceProvider.php)).

**Build.** Implement `OcrProviderInterface` for one local and one cloud option, for example:
- Tesseract through the command line (needs the `tesseract` binary on the server; document that shared hosting usually lacks it);
- or a cloud service such as Google Cloud Vision or AWS Textract (credentials stored encrypted).

Respect `max_pages` and the existing failure handling, which treats a failed OCR attempt as a warning.

### 8.3 Customer impersonation (superadmin) — Size: M

**Today.** Intentionally not built; [SUPERADMIN.md](SUPERADMIN.md) lists the required safeguards.

**Build only with all of these:** password reconfirmation, a required reason, a short-lived signed session, an always-visible banner, one-click exit, and a full audit trail (who, whom, why, when, and what was done during the session).

---

## Appendix: evidence index

Where each finding in this plan was confirmed in the code on 2026-12-07.

| Finding | Evidence |
|---|---|
| 12 of 17 Connections settings never read | Only `ConnectionRetentionService` reads `ConnectionSettingsService::current()` |
| All integrations use the fake connector | `connector_class => null` in `ConnectionIntegrationSeeder::integration()`; `FakeConnector` is the only `ConnectorInterface` implementation |
| OAuth callback does not exchange the code | `OAuthAuthorizationController::callback()` validates only `state`, `error` and `error_description` |
| No real payment checkout | `PaymentAttemptService` creates a `requires_action` attempt with instruction text only |
| Payment webhook accepts only the normalized format | `PaymentWebhookService::verify()` checks a PromptBot HMAC |
| Voice channel unavailable | `ChannelManager` maps `voice` to `UnavailableChannelAdapter` |
| No OCR provider | `KnowledgeServiceProvider` defaults to `NullOcrProvider` |
| Retention policies never applied | `data_retention_policies` is referenced only in `GovernanceController` |
| Privacy requests never processed | `privacy_requests` is referenced only in `GovernanceController` (insert and list) |
| `ticket.updated` / `csat.received` never sent | Only four `webhooks->record(...)` event names exist in `app/` |
| CSAT link never generated | No `signedRoute` / `temporarySignedRoute` call for `tenant.csat.submit` |
| Segments never evaluated | `contact_segments` is referenced only in `ExperienceController` |
| Lists have no members | No code writes to `contact_list_members` |
| Shifts not used in routing | `RoutingService` filters on presence only |
| Time off cannot be reviewed | No route or code sets `reviewed_by` / `reviewed_at` |
| Coaching cannot be created | `coaching_sessions` is only read |
| Saved reports unused | `saved_reports` is not referenced in `app/` |
| Create-only modules | No PUT, PATCH or DELETE routes for these modules in `routes/tenant.php`, except `automation.rules.toggle` |
| Updater only migrates | `UpdatePromptBotCommand::handle()` |
| Demo mode only gates the reset | `demo_mode` is referenced only in `ResetDemoCommand` |
| IMAP error not shown | `imap_last_error` appears only in the IMAP command, the IMAP service, the model and the migration |
