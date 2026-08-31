# Security model

What actually isolates a tenant, a widget visitor, and a stored credential from each other, and where the boundaries were tightened this session.

## Tenant isolation

PromptBot isolates tenants by **database, not by a `tenant_id` column and a global scope**. Each tenant gets its own physical MySQL database (`stancl/tenancy`, database-per-tenant). There is no single scope class whose removal reopens every table at once — the isolation is structural.

- `InitializeTenancyByDomain` resolves the tenant from the request's `Host` header before any tenant route runs; `PreventAccessFromCentralDomains` stops a tenant route being reached from the central domain.
- No `TrustProxies` configuration exists, so Laravel does not honor `X-Forwarded-Host` — the `Host` header used for tenant resolution reflects what the webserver actually received, not an attacker-supplied override.
- Central-only data (platform settings, billing, the tenant registry itself) uses the `central` connection explicitly via `UsesCentralConnection` or `config('tenancy.database.central_connection')` — never the default connection, which changes meaning depending on whether a tenant is active.

Cross-tenant regression coverage: `tests/Feature/Tenant/Administration/CrossTenantResourceIsolationTest.php` (provider configs, knowledge chunks, outbound deliveries, AI tool calls, AI approvals), `AIPlatformHardeningTest::test_tenant_a_cannot_see_tenant_b_ai_agents`, and `WebChatConversationIsolationTest` (below) for the widget's routing-layer boundary.

## WebChat widget session isolation

A widget session is authorized by **the specific conversation it created**, never by matching the visitor's typed email to an existing `Contact`. Email is not proof of identity.

Every `web_chat_visitors` row owns exactly one `conversation_id`, pinned via a `thread_reference` unique to that session's own UUID. Two sessions that happen to share a contact (the same email used twice) still resolve to two different conversations — sharing a contact for CRM purposes never implies sharing conversation history or write access. `identity_verified_at` exists on the schema and stays `null` until real verification (OTP/magic link) is implemented; nothing in the code sets it today, so nothing pretends an email address is identity.

Session tokens are opaque, hashed at rest (`session_token_hash`), scoped to one widget (`web_chat_widget_id`), and expire (`expires_at`). See `tests/Feature/Tenant/Widget/WebChatConversationIsolationTest.php` for the full attack-scenario coverage (victim-email impersonation, cross-visitor, cross-widget, cross-tenant, expired/invalid/modified/missing tokens).

## Credential storage

Every stored provider/channel credential (AI provider API keys, SMTP/IMAP passwords, WhatsApp/Messenger/Instagram tokens, Telegram bot tokens, Twilio credentials) follows the same pattern:

1. Stored in a single JSON/text column cast as `encrypted:array` (Laravel's own encryption, keyed off `APP_KEY`).
2. That column is listed in the model's `$hidden`, so it is **never serialized** — not to Inertia props, not to `toJson()`, not to an API resource — regardless of what relations happen to be eager-loaded.
3. The frontend receives only a boolean (`credential_configured`, or the per-group `credentialGroups.{smtp,imap,channel}` flags added this session) — never the value, never a partial value, never a hash of it.
4. Provider/channel health checks and error messages are passed through `ProviderErrorClassifier`, which maps a raw exception to one of a small set of safe codes (`authentication_failed`, `rate_limited`, `provider_unavailable`, `timeout`, `connection_failed`, `provider_error`) and a fixed safe message — the raw exception text (which can contain a leaked key in a provider's own error body) never reaches a stored `last_error_message` or the frontend.

Regression coverage: `tests/Unit/AI/ProviderTestMatrixTest.php` (credential redaction, safe-payload shape, error classification never leaking a key), `tests/Feature/Tenant/Admin/Channel/EmailChannelImapTest.php` (channel credentials never round-trip to the edit form).

A real bug in this area was found and fixed this session: `ChannelController::show()` eager-loaded `credential` with a column allowlist that excluded `encrypted_payload`, which broke `EmailChannelAdapter::validateConfiguration()` (it needs that column server-side to check whether SMTP/IMAP secrets are actually set) without ever being a real leak — `$hidden` on `ChannelCredential` already made the column-restriction redundant as a safety measure, and the fix (load the full row) is safe because that same `$hidden` protection stops it from ever reaching the browser.

## SSRF protection for provider/crawler endpoints

`UrlSafetyGuard` (`app/Services/Knowledge/Crawler/UrlSafetyGuard.php`) is the shared defence for any URL a tenant supplies that the server will then fetch — the knowledge-base crawler and every AI provider with a configurable base URL (`ollama`, `openai_compatible`).

- Validates on the **resolved IP**, not the hostname — a name with an A record pointing at `127.0.0.1` is caught.
- Blocks PHP's own private/reserved ranges (`FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE`, which covers RFC1918, loopback, and link-local — including the `169.254.169.254` cloud metadata address) plus an explicit CIDR blocklist for the RFC 5737 documentation ranges and known metadata hostnames (`metadata.google.internal`, `metadata.goog`, `kubernetes.default.svc`).
- Fails closed: a host that cannot be resolved is refused, not allowed through.
- A private/local endpoint (self-hosted Ollama, an internal OpenAI-compatible gateway) requires **two** explicit opt-ins to bypass: `AI_ALLOW_PRIVATE_PROVIDER_ENDPOINTS=true` at the platform level, and the tenant's own `allow_private_provider_endpoints` workspace setting. Neither alone is enough.

**Found and fixed this session:** the guard validates the configured URL once, as a string, at resolve time — it says nothing about a redirect *response* from that endpoint, and Guzzle follows redirects by default. A malicious or compromised custom/Ollama endpoint could 302 the request that actually carries data to an internal address, defeating the guard for the request that matters. Redirect-following is now disabled (`allow_redirects: false`) on every AI provider HTTP client the codebase constructs — six separate call sites, since the tenant-facing resolver and three central-platform provider classes each build their own client independently. Regression: `tests/Unit/AI/ProviderHttpClientSsrfTest.php` and `ProviderTestMatrixTest::test_every_resolved_provider_client_has_redirects_disabled`.

## AI tool execution and autonomous replies

The model recommends; PromptBot decides. Neither is optional, and neither is bypassed by any provider:

- A provider's tool-call response becomes a normalized `ToolCall` row, evaluated against a server-owned risk policy before anything executes. High/critical actions create an `ApprovalRequest` and wait — the model is never told an approval-gated action "succeeded" while it is actually `waiting_for_approval`.
- Autonomous replies are off by default at every layer (platform flag, plan feature, workspace setting, agent setting, channel assignment) and require grounding/citations, a healthy provider, available budget, and the inbound message still being the latest one before a send is attempted. See `docs/AI_PLATFORM.md` for the full gate list and `AutonomousSendGateTest`/`AIPlatformHardeningTest` for coverage.

## Inbound webhook signature verification

Every provider webhook controller (WhatsApp/Messenger/Instagram via Meta's `X-Hub-Signature-256` HMAC-SHA256, Telegram's static `X-Telegram-Bot-Api-Secret-Token`, Twilio SMS's `X-Twilio-Signature`) verifies with `hash_equals` before touching the payload, is bound to its tenant by the route itself, and dedups inbound events by `external_id`. Reviewed this session; no issues found.

Payment webhooks (`PaymentWebhookController` / `PaymentWebhookService`) are **not** native Stripe/PayPal/Khalti/eSewa signature verification — they are a single normalized contract: one `X-PromptBot-Signature` HMAC-SHA256 over the raw body, checked against the tenant's configured gateway and webhook secret, with normalized fields (`id`, `type`, `invoice_number`, `payment_reference`, `status`, `amount`, `currency`) and idempotent event/reference locking. A provider's own checkout adapter is responsible for translating that provider's native event into this shape before it reaches this endpoint. This has always been documented as a normalized contract, not presented as native per-provider verification — see `docs/BILLING_ARCHITECTURE.md`.

## File upload validation

Knowledge-base document uploads (`DocumentUploadService`) sniff the real MIME type from file content (`finfo`, not the client-supplied type or filename), require the extension to match a fixed map for that sniffed type, and structurally verify OOXML (docx/xlsx/pptx) files are genuine zip packages before trusting the extension. `OfficeOpenXmlExtractor` additionally guards every zip it opens against entry-count, uncompressed-size, and compression-ratio zip bombs, and rejects any entry path containing `..`. XML parsing throughout (OOXML, HTML extraction) never enables entity substitution, closing XXE. `PdfExtractor`'s regex-based text extraction previously called `gzuncompress`/`gzinflate` on content streams with no output cap — a small hostile PDF could inflate a stream to gigabytes and exhaust worker memory; fixed this session with a 16MB per-stream cap (`tests/Unit/Knowledge/PdfExtractorZlibBombTest.php`). Inbox attachment uploads (`AttachmentController`) use Laravel's `mimes` rule (content-sniffed, not extension-trusted) against a fixed image/document allowlist, derive the stored filename's extension from the detected type rather than the client's, and are always served back with a forced `Content-Disposition: attachment` regardless of stored MIME.

## Cache and lock key tenant-scoping

Every tenant-scoped cache or lock key found in the codebase (`AutoReplyConversationJob`, `GenerateConversationReplyJob`, `EmbedKnowledgeBaseJob`, `ReindexKnowledgeBaseJob`, `SyncKnowledgeSourceJob`, `KnowledgePermissionService`, `TenantSettingsService`, `EmbeddingService`, `TenantAgentRuntime`) prefixes with the tenant ID explicitly, independent of Stancl's `CacheTenancyBootstrapper` auto-tagging. This matters because tenant database primary keys are not globally unique — conversation `#4` in two different tenant databases are different rows — so an unscoped key would let one tenant's lock or cached value collide with another's. Reviewed this session; no issues found.

## Response headers

`App\Http\Middleware\SecurityHeaders` (global, every request) sets `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (denies camera/microphone/geolocation/payment), `X-Frame-Options: SAMEORIGIN`, and `Strict-Transport-Security` when the request is already HTTPS. No `Content-Security-Policy` is set: this app's asset pipeline (Vite dev server vs. built assets, Inertia, per-deployment custom domains) makes a correct CSP deployment-specific, and an untested one fails silently as a blank page rather than loudly — see the middleware's own docblock. A buyer who wants CSP should add it after confirming their own build output against it.

## What has not been independently re-audited this session

Live smoke tests against real third-party provider credentials (AI providers, payment gateways, channel APIs) — no live keys were available in this environment. Superadmin AI platform controls (kill switch, BYOK enforcement, plan gating) and a systematic central-vs-tenant migration placement review were not part of this pass.
