# Incomplete and Missing Features: Phased Plan

Audit date: 2026-12-07 (against `main` at `1fdf885`).

This is the short checklist. For each task's implementation details (files to change, approach, acceptance criteria and size estimates), see [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

The core helpdesk works end to end: inbox, tickets, tasks, customers, the email/chat/WhatsApp/Messenger/Instagram/Telegram/SMS channels, knowledge base, AI platform, superadmin, billing records and the customer portal. The remaining work is grouped into the phases below, in recommended order. Each phase ends with a "Done when" check.

---

## Phase 1: Finish in-progress work and quick wins

**Goal:** every setting and option already in the UI does what it says. These are small changes to code that already exists.

### Connections Settings (12 of 17 settings not wired)
Only the 5 retention settings are enforced, through `ConnectionRetentionService`. These are saved by [ConnectionSettingsService.php](../app/Services/Connections/ConnectionSettingsService.php) but nothing reads them:

- [ ] `default_sync_interval`: default schedule for new data sources
- [ ] `max_retry_count`: used by `RetryPolicyService` / `SyncRecoveryService`
- [ ] `request_timeout_seconds`: applied to connector calls
- [ ] `default_visibility`: applied when a connection is created
- [ ] `ai_tool_mode`: respected when exposing connection actions as AI tools
- [ ] `database_read_only_default`: applied to new database data sources
- [ ] `dangerous_action_approval`: enforced in `ConnectionActionPolicyService`
- [ ] `secret_redaction`: respected by `SecretRedactor`
- [ ] `webhook_signature_required`: enforced in `WebhookSecurityService`
- [ ] `logging_level`: respected by `ConnectionAuditService`
- [ ] `provider_quota_warning_percent`: warning raised from `ProviderRateLimitService`
- [ ] `action_rate_limit_per_hour`: enforced in `ConnectionActionExecutionService`

### Missing webhook events
- [ ] Send `ticket.updated` (it can be subscribed to but is never sent).
- [ ] Send `csat.received` (same problem).

### Small UI and docs fixes
- [ ] Show `email_channel_settings.imap_last_error` on the channel page, and in `promptbot:health`.
- [ ] Update [KNOWLEDGE_BASE.md](KNOWLEDGE_BASE.md): it still refers to the "future Agents module".
- [ ] Rewrite the last item of [RELEASE_CHECKLIST.md](RELEASE_CHECKLIST.md) ("No AI support feature … is enabled"), which contradicts the AI platform now shipped.

**Done when:** each Connections setting has a test showing it changes behaviour, and every subscribable webhook event is actually sent.

---

## Phase 2: Real app integrations

**Goal:** Connections talks to real providers instead of the simulated connector.

All 8 catalog integrations are seeded with `connector_class => null` in [ConnectionIntegrationSeeder.php](../database/seeders/ConnectionIntegrationSeeder.php), so [ConnectorManager.php](../app/Services/Connections/ConnectorManager.php) falls back to [FakeConnector.php](../app/Services/Connections/FakeConnector.php). It always passes connection tests, returns hardcoded resources and fixed sync numbers, and returns `fake_…` action results.

- [ ] Stop silent fallback: an integration with no real connector should show "not available" instead of reporting success.
- [ ] OAuth token exchange, storage and refresh. The callback in [OAuthAuthorizationController.php](../app/Http/Controllers/Tenant/Admin/Connections/OAuthAuthorizationController.php) currently only checks the state.
- [ ] Real connectors (`ConnectorInterface` implementations), suggested order:
  - [ ] Custom REST API (generic HTTP, unlocks many use cases)
  - [ ] MCP Server (MCP client for AI tools)
  - [ ] PostgreSQL (read-only queries through `DatabaseSafetyService`)
  - [ ] Google Drive
  - [ ] Notion
  - [ ] HubSpot
  - [ ] Slack
  - [ ] GitHub
- [ ] Keep `FakeConnector` for tests only.

**Done when:** each listed integration can connect, discover, sync and run actions against the real provider, and `FakeConnector` is never used outside tests.

---

## Phase 3: Online payments

**Goal:** customers can pay invoices online.

Stripe, PayPal, Khalti and eSewa can be selected in [SettingsController.php](../app/Http/Controllers/Admin/SettingsController.php), but portal "Pay" only records a `requires_action` attempt ([PaymentAttemptService.php](../app/Services/Platform/PaymentAttemptService.php)). The webhook accepts only PromptBot's own HMAC format ([PaymentWebhookService.php](../app/Services/Platform/PaymentWebhookService.php)).

- [ ] Checkout adapter interface: create a checkout session and redirect URL per provider.
- [ ] Native webhook adapters that verify each provider's signature and translate events into the existing normalized format.
- [ ] Providers:
  - [ ] Stripe
  - [ ] PayPal
  - [ ] Khalti
  - [ ] eSewa
- [ ] Saved payment methods and failed-payment retry through the real provider.
- [ ] Hide gateways in settings that have no adapter.

**Done when:** an invoice can be paid end to end in each provider's sandbox and is automatically marked paid.

---

## Phase 4: Compliance and data governance

**Goal:** retention and privacy controls actually take effect.

- [ ] **Retention enforcement:** a scheduled job that applies `data_retention_policies` (delete or anonymise messages, attachments, API logs, webhook logs and audit logs).
- [ ] **Privacy requests (GDPR):** process `privacy_requests`:
  - [ ] Export: produce a downloadable bundle of the contact's data.
  - [ ] Erasure: delete or anonymise across contacts, conversations, tickets and attachments.
  - [ ] Status tracking (pending, processing, completed, rejected) with audit entries.

**Done when:** a retention policy removes old data on schedule, and an export or erasure request completes end to end.

---

## Phase 5: Customer experience completion

**Goal:** CSAT, segments, lists and forms work as features, not just saved records.

- [ ] **CSAT:** generate the signed survey link (`tenant.csat.submit`) and send it automatically when a conversation or ticket is resolved, through the customer's channel.
- [ ] **Segments:** evaluate segment conditions to produce member contacts, and support more than one rule.
- [ ] **Contact lists:** add, remove and import contacts (`contact_list_members` is never written to).
- [ ] **Forms:** a field editor (add, reorder, remove fields and set required); forms currently use fixed default fields.

**Done when:** a resolved ticket triggers a CSAT survey that collects a response, segments show their matching contacts, and lists can hold contacts.

---

## Phase 6: Module management (edit, delete, pause) and workforce

**Goal:** everything that can be created can also be managed.

No edit, delete or pause routes exist in [routes/tenant.php](../routes/tenant.php) for these:

- [ ] **Operations:** queues, routing rules, SLA policies, escalations
- [ ] **Experience:** segments, lists, forms, CSAT surveys
- [ ] **Quality:** scorecards, reviews
- [ ] **Workforce:** shifts
- [ ] **Developer:** outbound webhooks (edit, pause, delete, rotate secret)
- [ ] **Automation:** edit and delete rules (currently only on/off)

Workforce and quality features:
- [ ] Use shifts (`workforce_shifts`) in routing and availability.
- [ ] Approve or reject time-off requests.
- [ ] Create coaching sessions (currently display only).
- [ ] Saved reports: use the `saved_reports` table or drop it.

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
