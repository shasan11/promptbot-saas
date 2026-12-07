# Incomplete and Missing Features

Audit date: 2026-12-07 (against `main` at `85b7a93` plus uncommitted Connections work).

The core helpdesk works end to end: inbox, tickets, tasks, customers, the email/chat/WhatsApp/Messenger/Instagram/Telegram/SMS channels, knowledge base, AI platform, superadmin, billing records and the customer portal. The items below are what remains.

## 1. Simulated or missing (the UI looks finished, the feature is not real)

### Connections / app integrations
- [ ] All 8 catalog integrations (Google Drive, HubSpot, PostgreSQL, Slack, GitHub, Custom REST, Notion, MCP Server) are seeded with `connector_class => null` in [ConnectionIntegrationSeeder.php](../database/seeders/ConnectionIntegrationSeeder.php), so [ConnectorManager.php](../app/Services/Connections/ConnectorManager.php) falls back to [FakeConnector.php](../app/Services/Connections/FakeConnector.php) for every one:
  - "Test connection" always succeeds.
  - Resource discovery returns hardcoded folders and tables.
  - Every sync reports the same fixed numbers (24 discovered, 3 created, 7 updated).
  - Actions return `fake_…` result IDs.
- [ ] The OAuth callback in [OAuthAuthorizationController.php](../app/Http/Controllers/Tenant/Admin/Connections/OAuthAuthorizationController.php) only verifies the state. It never exchanges the authorization code for tokens.
- [ ] The module has no HTTP client, external database driver or MCP client.
- [ ] To do: one real `ConnectorInterface` implementation per integration, plus token exchange, storage and refresh.

### Payment gateways
- [ ] Stripe, PayPal, Khalti and eSewa can be selected in [SettingsController.php](../app/Http/Controllers/Admin/SettingsController.php), but none has a checkout integration.
- [ ] Portal "Pay" only creates a `requires_action` payment attempt with the text "Continue in the configured payment provider checkout" ([PaymentAttemptService.php](../app/Services/Platform/PaymentAttemptService.php)). No checkout session or redirect is created.
- [ ] `/billing/webhooks/{provider}` accepts only PromptBot's normalized HMAC format ([PaymentWebhookService.php](../app/Services/Platform/PaymentWebhookService.php)). Each provider needs an adapter that verifies its native signature and translates its events.

### Channels
- [ ] Voice is listed as a channel type but uses `UnavailableChannelAdapter` ([ChannelManager.php](../app/Services/Channels/ChannelManager.php)).

### Knowledge base
- [ ] OCR for scanned PDFs: the setting exists, but the only provider included is `NullOcrProvider`, which does nothing.

## 2. Settings that are saved but never used

### Connections Settings page (current uncommitted work)
Only the 5 retention settings are enforced, through `ConnectionRetentionService`. These 12 are saved by [ConnectionSettingsService.php](../app/Services/Connections/ConnectionSettingsService.php) but nothing reads them:

- [ ] `default_sync_interval`
- [ ] `max_retry_count`
- [ ] `request_timeout_seconds`
- [ ] `default_visibility`
- [ ] `ai_tool_mode`
- [ ] `database_read_only_default`
- [ ] `dangerous_action_approval`
- [ ] `secret_redaction`
- [ ] `webhook_signature_required`
- [ ] `logging_level`
- [ ] `provider_quota_warning_percent`
- [ ] `action_rate_limit_per_hour`

### Governance / Developer
- [ ] **Data retention policies** are written to `data_retention_policies`, but no scheduled job deletes or anonymises anything.
- [ ] **Privacy requests (GDPR export/erasure)** are recorded in `privacy_requests` but never processed. There is no export, no erasure and no status change.
- [ ] **Outbound webhooks:** `ticket.updated` and `csat.received` can be subscribed to, but the app never sends either event.

### Experience
- [ ] **CSAT:** surveys can be created and a signed submission route exists (`tenant.csat.submit`), but nothing generates or sends the survey link to customers, so no responses can arrive.
- [ ] **Segments:** conditions are saved but never applied, so a segment never contains any contacts.
- [ ] **Contact lists:** nothing writes to `contact_list_members`, so contacts cannot be added to a list.

### Workforce and Quality
- [ ] Shifts (`workforce_shifts`) are recorded but don't affect routing, presence or availability.
- [ ] Time-off requests have no approve or reject step.
- [ ] Coaching sessions are shown but cannot be created.

### Reporting
- [ ] The `saved_reports` table exists but nothing uses it.

## 3. Create-only modules (no edit, delete or pause)

No edit, delete or pause routes exist in [routes/tenant.php](../routes/tenant.php) for these:

- [ ] **Operations:** queues, routing rules, SLA policies, escalations.
- [ ] **Experience:** segments, lists, forms, CSAT surveys. Forms are created with fixed default fields and there is no field editor.
- [ ] **Quality:** scorecards, reviews.
- [ ] **Workforce:** shifts.
- [ ] **Developer:** outbound webhooks.
- [ ] **Automation:** rules can only be switched on or off.

## 4. Commercial and release items

- [ ] **Updater:** `promptbot:update` ([UpdatePromptBotCommand.php](../app/Console/Commands/Commercial/UpdatePromptBotCommand.php)) only runs migrations and reseeds permissions. It doesn't download or replace files and has no rollback.
- [ ] **Demo mode:** `DEMO_MODE` only controls `demo:reset`. Nothing blocks destructive actions or hides real secrets in a demo workspace. `demo:reset` is also not scheduled.
- [ ] **Release checklist:** every item in [RELEASE_CHECKLIST.md](RELEASE_CHECKLIST.md) is unchecked. Its last item ("No AI support feature … is enabled") contradicts the AI platform now shipped and needs rewriting.
- [ ] **Tenant REST API** ([routes/tenant-api.php](../routes/tenant-api.php)) is read-only: it lists contacts, conversations and tickets, with no single-record, create or update endpoints.
- [ ] **IMAP errors:** `email_channel_settings.imap_last_error` is stored but never shown in the UI.
- [ ] **Customer impersonation** in superadmin is documented as a future capability ([SUPERADMIN.md](SUPERADMIN.md)).
- [ ] **Stale doc:** [KNOWLEDGE_BASE.md](KNOWLEDGE_BASE.md) still refers to the "future Agents module", though AI Agents now exist.

## Suggested priority

1. Real integration connectors and OAuth token exchange. The UI currently reports success for actions that don't happen.
2. Payment gateway checkout and webhook adapters. Customers can't pay online.
3. Wire up the 12 unused Connections settings. This is the work already in progress.
4. Data retention enforcement and privacy request processing (compliance).
5. CSAT link delivery, segment evaluation, list membership, and the missing webhook events.
6. Edit, delete and pause actions for the create-only modules.
7. Commercial packaging: updater, demo-mode guard, release checklist.
