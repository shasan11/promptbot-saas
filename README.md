# PromptBot

PromptBot 1.0.0 is a self-hosted, multi-tenant omnichannel helpdesk built with Laravel 13, React, Inertia, and MySQL. It provides customer management, channels (email — including IMAP polling — web chat, WhatsApp, Messenger, Instagram, Telegram, SMS), unified inbox, tickets, tasks, deterministic automation, SLA, forms, portal/help center, CSAT, reporting, quality, workforce basics, and developer/security controls.

AI is a fully optional, tenant-scoped module (Neuron AI, multi-provider: OpenAI, Anthropic, Google Gemini, Mistral, xAI, Ollama, and OpenAI-compatible endpoints) — see [docs/AI_PLATFORM.md](docs/AI_PLATFORM.md). A workspace that never configures a provider gets the deterministic helpdesk with no AI behavior at all; nothing about installing or running PromptBot requires an AI provider key. Where AI is enabled, it drafts and can autonomously send grounded, cited replies under an explicit, multi-layer safety gate — it never executes a tool or sends a high-risk action without a server-owned policy decision, and autonomous sending is off by default at every layer.

## Documentation

- [CodeCanyon buyer guide](docs/CODECANYON_BUYER_GUIDE.md)
- [Installation](docs/INSTALLATION.md)
- [cPanel setup](docs/CPANEL_SETUP.md)
- [Multitenancy](docs/MULTITENANCY.md)
- [Tenant provisioning](docs/TENANT_PROVISIONING.md)
- [Customer portal](docs/CUSTOMER_PORTAL.md)
- [Billing architecture](docs/BILLING_ARCHITECTURE.md)
- [Superadmin control plane](docs/SUPERADMIN.md)
- [Website CMS and SEO](docs/CMS.md)
- [Upgrade guide](docs/UPGRADING_TENANTS.md)
- [Release checklist](docs/RELEASE_CHECKLIST.md)
- [Tenant AI platform](docs/AI_PLATFORM.md)
- [Security model](docs/SECURITY_MODEL.md)
- [Queue architecture](docs/QUEUE_ARCHITECTURE.md)
- [Outbound delivery](docs/OUTBOUND_DELIVERY.md)
- [Troubleshooting](docs/TROUBLESHOOTING.md)
- [Changelog](CHANGELOG.md)

## Development

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan test
```

For production, follow the buyer guide, run a persistent queue worker, invoke `schedule:run` every minute, keep `APP_DEBUG=false`, and back up the central database, every tenant database, `.env`, and uploads.
