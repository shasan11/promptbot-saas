# Billing Architecture

Billing is owned by a Customer Account, while a subscription normally belongs to one service. This removes the former one-tenant/one-customer assumption without discarding historical tenant links.

## Data ownership

- `subscriptions.customer_account_id` identifies the payer and `tenant_id` identifies the covered service.
- `billing_profiles` stores legal name, email, tax identifier, address, currency, and invoice-delivery data separately from login profiles.
- `invoices.customer_account_id` is mandatory for new account billing. `tenant_id` is populated for per-service invoices and null for consolidated invoices.
- Invoice items can reference their tenant, subscription, and plan, so a consolidated document remains auditable by service.
- Invoice billing snapshots preserve the issued legal details even after a profile changes.
- Payments and refunds retain account and invoice associations; payment allocation stays historical. Refund and recurring-invoice idempotency keys prevent duplicate financial records.
- `subscription_events` records old/new plan and interval, effective timing, actor, reason, and metadata.
- `payment_attempts` is the provider-neutral, idempotent boundary for invoice payment and failed-payment retry requests.
- Coupons support plan scope, validity/redemption limits, and once/forever/repeating duration; invoice items and redemption records preserve the historical discount.

## Modes and calculations

Per-service billing creates an invoice for one subscription/service. Consolidated billing creates one account invoice with item-level service associations. Both use the same invoice service and calculation path, and the Superadmin invoice/payment forms support either scope.

MRR normalizes annual subscriptions by dividing annual price by 12. ARR is MRR multiplied by 12. Only recurring active/trial-eligible states are included; one-time payments and invoice totals are not treated as recurring revenue.

Invoice totals are calculated from immutable item quantity and unit amount, then discount and tax. The applicable billing profile is copied into `billing_snapshot`. Currency is explicit and values are stored as decimal amounts.

## Subscription lifecycle

Immediate plan changes calculate the unused fraction of the current billing period. The configured proration policy can disable adjustments, issue an immediate upgrade invoice, or carry a signed adjustment to the next renewal. Downgrade credits are carried forward, multiple pending adjustments are accumulated, and proration lines are excluded from coupon discounts.

Plan changes may be immediate or scheduled for period end. Scheduled changes populate pending plan/interval/effective fields and do not rewrite the current plan prematurely. Cancellation supports immediate or period-end behavior; resume clears a pending cancellation. Every mutation creates an event and customer-account activity entry inside a database transaction.

The hourly `subscriptions:process-lifecycle` scheduler applies due changes and cancellations, advances trial/renewal periods, creates idempotent renewal invoices, and moves overdue subscriptions into `past_due` after the configured grace period. Billing-driven suspension is marked in subscription metadata so payment recovery can reactivate only a billing-suspended tenant, never one suspended later by an administrator.

Controllers authorize the subscription and delegate lifecycle rules to `SubscriptionChangeService`. Invoice construction is delegated to `InvoiceService`; account summaries are delegated to `CustomerPortalService`.

## Gateway boundary

Stored portal payment methods contain provider references and display-safe metadata only. Raw card numbers or secrets are never stored. Provider-backed methods can be added from an opaque client-side token, made default, or removed. The manual gateway instead presents remittance/support instructions. Payment and retry clicks create one `payment_attempts` row per account/invoice/idempotency key.

Online payment goes through one gateway adapter per provider (`app/Services/Billing/Gateways`, interface `App\Contracts\Billing\PaymentGateway`), chosen by **Default gateway** in Admin > Settings > Payments. "Pay invoice" creates the attempt, opens the provider's checkout and sends the customer there (eSewa through an auto-submitted signed form). The attempt stores the provider's reference (Stripe Checkout Session, PayPal order, Khalti `pidx`, eSewa `transaction_uuid`).

An invoice is marked paid only from what the provider confirms:

| Provider | Confirmed by | Settings |
|---|---|---|
| Stripe | `checkout.session.*` webhooks to `/billing/webhooks/stripe`, verified with `Stripe-Signature`; the session is also read when the customer returns | secret key `sk_…`; webhook secret `whsec_…` |
| PayPal | the order is captured when the customer returns; `PAYMENT.CAPTURE.*` webhooks to `/billing/webhooks/paypal` are verified with PayPal's verify-webhook-signature API | public key = client ID; secret key = client secret; webhook secret = webhook ID |
| Khalti | server-side lookup of the `pidx` (no webhooks) | secret key |
| eSewa | the return `data` signature, then eSewa's status API (no webhooks) | public key = product code; secret key = merchant secret |

**Gateway mode** (sandbox or live) picks the PayPal, Khalti and eSewa endpoints; Stripe follows its key. Khalti and eSewa take NPR only. The return page never trusts its query string; `billing:reconcile-payments` (every 10 minutes) asks the provider about checkouts whose customer never came back or whose webhook was missed.

Every confirmation, whichever path it arrives by, goes through `PaymentWebhookService::record()` as a normalized event with the ID `{reference}:{status}`. Event IDs and payload hashes are persisted in `payment_webhook_events`, so a replayed webhook, or the same payment reported by the webhook and the return page, is recorded once. Amount and currency are checked against the invoice. A webhook with a bad signature is answered 401 and logged.

Portal invoice detail includes billing snapshots, item-level workspace attribution, discounts, tax, payments, outstanding state, a dependency-free PDF download, and a provider/manual Pay action. Failed payment rows expose Retry, Update method, and Contact support actions; tax inclusion, grace period, plan timing, and immediate-cancellation behavior are settings-driven.

## Backfill

The additive migration first creates nullable account foreign keys, creates one deterministic legacy Customer Account per existing tenant, then backfills subscriptions, invoices, payments, and support tickets. Existing tenant links remain valid. Operators should compare null-account counts and revenue totals before enabling portal billing.
