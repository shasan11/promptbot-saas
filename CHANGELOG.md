# Changelog

## Unreleased

- Added the tenant-scoped, optional AI platform: multi-provider (OpenAI, Anthropic, Gemini, Mistral, xAI, Ollama, OpenAI-compatible) agents, RAG knowledge grounding with citations, tool calling with server-owned risk policy and approvals, autonomous replies with a multi-layer safety gate (off by default), evaluations, and usage/cost tracking. See [docs/AI_PLATFORM.md](docs/AI_PLATFORM.md).
- Fixed a WebChat widget vulnerability where a session was authorized by matching a typed email to an existing contact rather than by the session's own conversation — see [docs/SECURITY_MODEL.md](docs/SECURITY_MODEL.md).
- Fixed a queue misconfiguration where a job dispatched from a tenant request could be written into that tenant's own database instead of the central one, invisible to workers — see [docs/QUEUE_ARCHITECTURE.md](docs/QUEUE_ARCHITECTURE.md).
- Added a durable outbound-delivery layer (retry with backoff, crash recovery) for every customer-facing send — see [docs/OUTBOUND_DELIVERY.md](docs/OUTBOUND_DELIVERY.md).
- Added real IMAP polling for email channels (previously a non-functional form option).
- Closed an SSRF gap where a custom AI provider endpoint could redirect a request past the existing endpoint-safety check.
- Added `promptbot:health` for operational diagnostics, and a CI workflow.
- Fixed a zlib-bomb gap in PDF text extraction where a small hostile PDF could inflate a content stream to gigabytes and exhaust worker memory; decompression is now capped. See [docs/SECURITY_MODEL.md](docs/SECURITY_MODEL.md).
- Fixed the "Allow tenant bring-your-own-key" platform-administrator toggle: it existed in the superadmin AI settings screen but was never actually enforced, so tenants could configure their own AI provider credentials regardless of the switch. Now enforced on create/update, with the tenant-facing Providers screen reflecting the platform's decision.
- Added `App\Http\Middleware\SecurityHeaders` (global): `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `X-Frame-Options`, and `Strict-Transport-Security` over HTTPS, on every response.
- Audited and confirmed sound, no changes needed: inbound provider webhook signature verification, payment webhook handling (a documented normalized contract, not native per-provider verification), the rest of the file-upload validation path (magic-byte sniffing, zip-bomb/XXE/path-traversal guards, crawler SSRF/redirect/size limits), and cache/lock key tenant-scoping across every job and service that uses one.
- Improved AI reply quality and follow-up handling: agent/inbox replies and widget knowledge answers now send real conversation turns to the model instead of a flattened transcript string, so follow-ups like "how much does it cost?" resolve against what was actually said; the widget path previously sent no history at all. Both paths now explicitly address every part of a compound question instead of only the first. Default `temperature`/`max_tokens` raised from `0.2`/`1200` to `0.4`/`2048` for warmer, less clipped answers. See [docs/AI_PLATFORM.md](docs/AI_PLATFORM.md#conversation-quality).

## 1.0.0 - 2026-08-08

- Initial commercial omnichannel helpdesk release.
- Multi-tenant customer management, channels, unified inbox, tickets, and tasks.
- Queues, deterministic routing, presence, business-hours SLA, and escalations.
- Saved replies, macros, deterministic automation rules, notifications, segments, lists, and import/export.
- Forms, customer portal, public help center, CSAT, reporting, quality, and workforce basics.
- Scoped developer API keys, signed outbound webhooks, audit, retention, privacy, and usage controls.
- Web installer support, tenant provisioning, update command, demo seeding, and deployment documentation.

This product contains no AI-generated reply, classification, summarization, routing, sentiment, or automation behavior.
