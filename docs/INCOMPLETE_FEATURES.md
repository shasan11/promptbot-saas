# Incomplete and Missing Features: Phased Plan

Audit date: 2026-12-07 (against `main` at `1fdf885`).

This is the short checklist. For each task's implementation details (files to change, approach, acceptance criteria and size estimates), see [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

The core helpdesk works end to end: inbox, tickets, tasks, customers, the email/chat/WhatsApp/Messenger/Instagram/Telegram/SMS channels, knowledge base, AI platform, superadmin, billing records and the customer portal. The remaining work is grouped into the phases below, in recommended order. Each phase ends with a "Done when" check.

---

## Phase 1: Finish in-progress work and quick wins

**Goal:** every setting and option already in the UI does what it says. These are small changes to code that already exists.

### Connections Settings (12 of 17 settings not wired)
Only the 5 retention settings are enforced, through `ConnectionRetentionService`. These are saved by [ConnectionSettingsService.php](../app/Services/Connections/ConnectionSettingsService.php) but nothing reads them:

- [x] `default_sync_interval`: default schedule for new data sources, started by `connections:run-due-syncs` (done in Phase 2).
- [x] `max_retry_count`: used by `RetryPolicyService` / `SyncRecoveryService`
- [x] `request_timeout_seconds`: applied to every connector call and as the PostgreSQL statement timeout (done in Phase 2).
- [x] `default_visibility`: applied when a connection is created. New `visibility` column (`workspace` / `owner_only`), enforced on every Connections page and in the AI agent tool picker.
- [x] `ai_tool_mode`: respected when exposing connection actions as AI tools
- [x] `database_read_only_default`: applied to new database data sources
- [x] `dangerous_action_approval`: enforced in `ConnectionActionPolicyService`. When on, high-risk actions by people and workflows need approval. Critical actions, and high or critical actions requested by an AI agent, always need approval.
- [x] `secret_redaction`: locked on. The Settings page shows it as "Always on".
- [x] `webhook_signature_required`: enforced in `WebhookSecurityService`
- [x] `logging_level`: respected by `ConnectionAuditService`
- [x] `provider_quota_warning_percent`: warning raised from `ProviderRateLimitService`, as an audit entry and a "Connection alerts" notification
- [x] `action_rate_limit_per_hour`: enforced in `ConnectionActionExecutionService`, together with the per-agent `rate_limit_per_hour` on grants, which was also never enforced before

### Missing webhook events
- [x] Send `ticket.updated`. Sent by a model observer, so edits, automation and merges all send it.
- [x] Send `csat.received`.

### Small UI and docs fixes
- [x] Show `email_channel_settings.imap_last_error` on the channel page, and in `promptbot:health`.
- [x] Update [KNOWLEDGE_BASE.md](KNOWLEDGE_BASE.md): it still refers to the "future Agents module".
- [x] Rewrite the last item of [RELEASE_CHECKLIST.md](RELEASE_CHECKLIST.md) ("No AI support feature … is enabled"), which contradicts the AI platform now shipped.

### Bugs found and fixed during Phase 1
- [x] Connections → Databases returned a server error whenever it loaded data sources: the eager-load closure passed a relation where an Eloquent builder was required.
- [x] Seeded sample "search" actions declared no input fields under a strict schema, so they rejected every input, including a search query.
- [x] `AnalyzeTicketJob` failed for every new ticket when AI was enabled but no AI agent was deployed ("Deploy an AI agent before using ticket AI."). In production the job failed each time. With a `sync` queue it also rolled back the ticket being created. The job now skips analysis when no agent is active.
- [x] An AI agent's high-risk connection action never ran after a person approved it. The connection layer asked for approval again, nothing ever granted it, and the approval was still marked "Executed". `ConnectionActionExecutionService::execute()` now takes `approved: true` from `AIToolExecutionService::executeApproved()`. That skips only the approval step; permissions, rate limits and the circuit breaker still apply. `executeApproved()` refuses requests that are not approved, and an approved action that does not complete now marks the approval "Failed".

**Done when:** each Connections setting has a test showing it changes behaviour, and every subscribable webhook event is actually sent.

---

## Phase 2: Real app integrations

**Goal:** Connections talks to real providers instead of the simulated connector.

**Status (2026-12-07):** the foundation and all eight connectors are built and tested against faked provider APIs. None has been checked against a real account yet.

- [x] Stop silent fallback. An app with no connector shows "Coming soon" and cannot be connected; any call to it fails with `CONNECTOR_UNAVAILABLE` and moves the connection to "Needs attention" without opening its circuit breaker. `CONNECTIONS_FAKE_CONNECTOR` (`off` / `fallback` / `always`) decides when [FakeConnector.php](../app/Services/Connections/FakeConnector.php) may stand in; it is `off` by default and `always` in tests.
- [x] Sample connections are seeded only on demo sites (`CONNECTIONS_SEED_SAMPLES`, default `DEMO_MODE`). New workspaces start with none.
- [x] Shared HTTP base ([AbstractHttpConnector.php](../app/Services/Connections/Connectors/AbstractHttpConnector.php)): SSRF checks on every URL and redirect hop, no redirects to another host, the workspace request timeout, provider rate-limit headers and back-off, circuit breaker, redacted request log, OAuth token refresh.
- [x] `request_timeout_seconds` and `default_sync_interval` now take effect. New data sources get the default schedule, and `connections:run-due-syncs` (every 5 minutes) starts syncs that are due.
- [x] OAuth token exchange, storage and refresh:
  - One redirect URI for every workspace: `APP_URL/connections/oauth/callback`. The state starts with the workspace ID, so the platform-domain callback knows which workspace to open.
  - OAuth apps: the platform admin enters one per provider in Admin > Settings > Connection OAuth apps; a workspace can enter its own in Connection settings, which takes precedence.
  - Tokens are stored encrypted with their expiry. They are refreshed within 5 minutes of expiry, under a per-connection lock. A revoked refresh token moves the connection to "authentication required" and tells its owner once.
  - Granted scopes are compared with requested ones; missing ones are shown on the connection.
- [x] Real connectors (`ConnectorInterface` implementations), suggested order:
  - [x] Custom REST API: base URL and credentials on the connection; "API operations" become actions (path values URL-encoded, inputs checked against their schema) and GET operations can be synced.
  - [x] MCP Server: Streamable HTTP transport only (older SSE-only servers are not supported). Discovery registers tools switched off, with a risk level from their annotations; rediscovery keeps the policy chosen for each tool.
  - [x] PostgreSQL: read-only session with the request timeout as statement timeout, one allowed schema, sensitive columns never read, incremental sync by column, and a "Look up records" action. Needs the `pdo_pgsql` PHP extension.
  - [x] Google Drive: folders are the resources. Syncing a folder reads the files directly in it: Docs and Slides as plain text, Sheets as CSV (first sheet), and plain-text files. A file is read again only when it changes; removed files stop being used in answers.
  - [x] Notion: shared pages and databases. Syncing reads a page and its direct child pages, or a database's entries, with blocks converted to text.
  - [x] HubSpot (OAuth or private app token): contacts, companies, deals and tickets sync incrementally by last-modified time, 500 records per sync. Actions: search contacts, create note, update contact (needs approval).
  - [x] Slack: channels. Syncing makes one document per channel per day (UTC); the first sync reads 30 days. The app must be invited to a channel first. Action: send message (needs approval).
  - [x] GitHub (OAuth or personal access token): repositories. Syncing reads the documentation files (Markdown, text, reStructuredText, AsciiDoc) on the default branch. Actions: search issues, create issue (needs approval).
- [x] Synced content reaches the knowledge base. A discovered resource becomes a data source from the connection page ("Use as data source"), with a knowledge base chosen there; Drive, Notion, GitHub and Slack text goes through the normal document pipeline ([ConnectionKnowledgeIngestionService.php](../app/Services/Connections/ConnectionKnowledgeIngestionService.php)).
- [x] `FakeConnector` is used only in tests, or on demo sites with `CONNECTIONS_FAKE_CONNECTOR=fallback`.

Known gaps after this step:
- No connector has been checked against a real account yet; the tests use faked HTTP and a faked database client.
- Google Drive does not read PDFs, images or Office files yet, and does not go into subfolders. It lists the folder on each sync rather than using Drive change tokens.
- Notion reads nested blocks one level deep only.
- GitHub's default OAuth scopes do not include reading private repositories; request `repo` to sync them.
- HubSpot records are kept for search and workflows, not added to knowledge bases.
- PostgreSQL over an SSH tunnel is not supported, so the SSH key option was removed from the app.

**Done when:** each listed integration can connect, discover, sync and run actions against the real provider, and `FakeConnector` is never used outside tests.

---

## Phase 3: Online payments

**Goal:** customers can pay invoices online.

**Status (2026-12-07):** checkout and confirmation work for all four providers against faked provider APIs; none has been tried in a real sandbox yet. Saved payment methods are next. See [BILLING_ARCHITECTURE.md](BILLING_ARCHITECTURE.md).

- [x] Checkout adapter interface ([PaymentGateway.php](../app/Contracts/Billing/PaymentGateway.php)): "Pay invoice" opens the provider's checkout and sends the customer there.
- [x] Native webhook verification (Stripe signature, PayPal verification API), translated into the existing normalized, idempotent recording. The PromptBot-only `X-PromptBot-Signature` format was removed.
- [x] Providers:
  - [x] Stripe (Checkout Session)
  - [x] PayPal (Orders v2, captured on return)
  - [x] Khalti (ePayment, confirmed by lookup; NPR)
  - [x] eSewa (ePay v2 signed form, confirmed by status API; NPR)
- [x] Return page in the portal, and `billing:reconcile-payments` every 10 minutes for customers who never come back.
- [x] Failed-payment retry opens a new checkout.
- [x] Settings: "Gateway mode" (sandbox or live), per-provider field help, and the gateway list comes from the adapters.
- [ ] Saved payment methods through the provider (for example a Stripe SetupIntent). The page still accepts an opaque token without a provider call.
- [ ] Automatic charging of renewal invoices with a saved method.
- [ ] Refunds through the provider API (refunds are still recorded by hand).

**Done when:** an invoice can be paid end to end in each provider's sandbox and is automatically marked paid.

---

## Phase 4: Compliance and data governance

**Goal:** retention and privacy controls actually take effect.

**Status (2026-12-07):** done. See the Phase 4 decisions in [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md#phase-4-compliance-and-data-governance).

- [x] **Retention enforcement:** `governance:apply-retention` runs daily at 04:00 and applies `data_retention_policies` (delete or anonymise messages, attachments, API logs, webhook logs and audit logs). Messages and attachments are only touched in closed or resolved conversations. A **Dry run** button on the Retention tab shows the counts first.
- [x] **Privacy requests (GDPR):** process `privacy_requests`:
  - [x] Export: a ZIP of the contact's data and files, downloaded through a signed link and deleted after 7 days.
  - [x] Erasure: anonymise or delete across contacts, conversations, tickets and attachments. Ticket and conversation rows are kept for reporting. Approving requires typing `ERASE`.
  - [x] Status tracking (pending, processing, completed, rejected, failed) with audit entries that hold no personal data.
- [ ] Optional: customers submit privacy requests from the customer portal.

**Done when:** a retention policy removes old data on schedule, and an export or erasure request completes end to end.

---

## Phase 5: Customer experience completion

**Goal:** CSAT, segments, lists and forms work as features, not just saved records.

**Status (2026-12-07):** Implemented all four items.

- [x] **CSAT:** Send one seven-day signed survey link per resolved resource through its channel. Edit channel eligibility and send delay, accept one response, and preserve the `csat.received` webhook.
- [x] **Segments:** Evaluate nested rules against contacts, tags and custom fields. Show and export matches, use live membership in automation and routing, and refresh cached counts at 04:30.
- [x] **Contact lists:** Add and remove members individually or in bulk, import via the contact CSV queue, copy matching contacts from a segment, and export the resulting list.
- [x] **Forms:** Add, remove, reorder and map fields. Validate and record each submission, create the mapped ticket, and keep uploaded files private.

The first eligible active survey sends for each resource. Segment-to-list adds copy membership at the time of the action. Forms match by mapped email or phone and use ticket routing when no receiving team is set.

**Done when:** a resolved ticket triggers a CSAT survey that collects a response, segments show their matching contacts, and lists can hold contacts.

---

## Phase 6: Module management (edit, delete, pause) and workforce

**Goal:** everything that can be created can also be managed.

**Status (2026-12-07):** Implemented 6.1–6.3. See the decisions in [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md#phase-6-module-management-and-workforce).

- [x] **Operations:** Manage queues, routing rules, SLA policies and escalations. Reassign open work or pause before deleting an in-use queue or SLA policy.
- [x] **Experience:** Manage segments, lists, forms and CSAT surveys. Permanent deletion of a form with submissions requires explicit confirmation.
- [x] **Quality:** Manage scorecards and reviews. Review criteria stay tied to the original scorecard version.
- [x] **Workforce:** Edit, cancel and copy shifts. Opt in to shift-aware routing, approve or reject time off, and notify the requester.
- [x] **Developer:** Manage outbound webhooks, rotate signing secrets, and send signed test events through the guarded delivery queue.
- [x] **Automation:** Edit groups of conditions and actions, pause or resume rules, and delete rules.
- [x] **Coaching:** Create sessions from reviews, add action items, and mark sessions completed.
- [x] **Saved reports:** Save filters and columns and email the CSV daily or weekly at 08:00 in the workspace timezone.

**Done when:** every module above supports full create, edit, delete and pause, and shifts and time-off affect who gets assigned work.

---

## Phase 7: Commercial packaging and release

**Goal:** ready to sell and update safely.

- [ ] **Updater:** extend `promptbot:update` ([UpdatePromptBotCommand.php](../app/Console/Commands/Commercial/UpdatePromptBotCommand.php)) beyond migrations: file update, pre-update backup check, rollback.
- [ ] **Demo mode guard:** when `DEMO_MODE` is on, block destructive actions and hide real secrets.
- [ ] **Demo reset schedule:** schedule `demo:reset` for allow-listed demo workspaces.
- [ ] **Tenant REST API:** add single-record, create and update endpoints (currently it only lists contacts, conversations and tickets) ([routes/tenant-api.php](../routes/tenant-api.php)).
- [ ] Work through every item in [RELEASE_CHECKLIST.md](RELEASE_CHECKLIST.md).

**Done when:** the release checklist is fully ticked and a test update plus rollback succeeds on a copy of production.

---

## Phase 8: Later and optional

**Goal:** extra capabilities, not required for release.

- [ ] **Voice channel:** currently uses `UnavailableChannelAdapter` ([ChannelManager.php](../app/Services/Channels/ChannelManager.php)); either build an adapter (for example, Twilio Voice) or hide the option.
- [ ] **OCR for scanned PDFs:** add a real provider in place of `NullOcrProvider` (for example, Tesseract or a cloud OCR service).
- [ ] **Customer impersonation (superadmin):** only with the safeguards listed in [SUPERADMIN.md](SUPERADMIN.md): password reconfirmation, a reason, a short-lived signed session, a visible banner, one-click exit and full auditing.
