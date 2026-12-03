# Invoice & Subscription Engine

A subscription billing engine built with Laravel 13 and PHP 8.3: plans, free trials, a checked state machine, idempotent invoice generation, proration, cancellation modes, a dunning ladder, renewal reminders and MRR. Payments are simulated, so nothing here talks to a real processor or moves money.

Built by Abdallah Elhasany | عبدالله الحسني.

## What it does

| Area | Behaviour |
| --- | --- |
| Plans | Monthly and yearly intervals, price in cents, optional trial days. |
| Trials | A trial creates no invoice. The first invoice is issued when it ends. One trial per customer. |
| State machine | `trialing`, `active`, `past_due`, `canceled`, `expired`. Only the transitions in `SubscriptionStatus::allowedTransitions()` are possible, each one is logged in `subscription_events`. `canceled` and `expired` are terminal. |
| Invoice generation | `billing:generate-invoices` bills every subscription whose period ended. Invoices are numbered `INV-000001`, gapless and sequential. A unique key on `(subscription_id, type, period_start)` plus an existence check make it safe to run twice, or after a crash. Missed periods are caught up one invoice each. |
| Billing day | The anchor day is kept: a subscription started on Jan 31 bills Feb 28, then Mar 31. |
| Proration | Same interval: credit for the unused time on the old plan, charge for the rest of the period on the new plan, to the second, integer cents. Different interval: unused credit, new period starts now. A downgrade becomes account credit applied to the next invoice. A declined payment rolls the whole change back. |
| Cancellation | *At period end*: service continues, the invoice for the period already billed stays, no invoice follows, the subscription ends as `canceled`. It can be withdrawn. *Now*: ends immediately, unpaid invoices are voided, paid invoices stay (no refunds). |
| Dunning | A failed charge makes the subscription `past_due`. Retries run 1, 3 and 7 days after the first failure (`config/billing.php`). If the last retry fails it becomes `expired` and open invoices become `uncollectible`. A customer retry (after changing card) recovers it at once and does not use up a ladder step. |
| Reminders | `billing:send-reminders` emails customers 3 days before renewal or trial end, once per period. Subscriptions set to cancel are not reminded. |
| MRR | Yearly plans count at price / 12. Trials are excluded. Past due is counted and also shown as at risk. |
| UI | Customer billing page (plan, status, invoices, change plan, cancel, payment method), plans page, invoice page with payment attempts, subscription history, admin overview with MRR and status filters. |

## Billing model

Billing is in advance. The invoice for a period is issued when that period starts (when the trial ends, or at each renewal). So a customer who cancels at period end has already been invoiced for what they use, and the engine simply declines to start the next period.

## Architecture

- `app/Services/Billing`: `SubscriptionStateMachine`, `InvoiceIssuer`, `InvoiceNumberGenerator`, `PaymentCollector`, `BillingCycleService`, `DunningService`, `ProrationCalculator`, `RenewalReminderService`, `MrrCalculator`, `SimulatedPaymentGateway`.
- `app/Actions/Billing`: `SubscribeToPlan`, `ChangePlan`, `CancelSubscription`. Each runs in a transaction and locks the subscription row.
- `app/Contracts/PaymentGateway`: the seam for a real processor.
- Form Requests validate input, `SubscriptionPolicy` and `InvoicePolicy` guard every read and write. Admins can read any subscription or invoice, only the owner can manage one.
- Money is integer cents everywhere. Rounding is half up in `Money::ratio`.
- Migrations avoid database specific features and run on MySQL and SQLite.

## Simulated payments

The payment method on a subscription is a token. `tok_visa` always succeeds, `tok_declined` and `tok_insufficient_funds` always fail. Swap `SimulatedPaymentGateway` for a real implementation of `PaymentGateway` to connect a processor.

## Run it

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Open http://localhost:8000. Demo accounts, password `password`: `admin@billing.test`, `alice@billing.test` (active, upgraded and downgraded, holds credit), `bruno@billing.test` (yearly), `carla@billing.test` (trialing), `dev@billing.test` (past due, mid dunning), `eman@billing.test` (cancels at period end), `farid@billing.test` (expired).

The seeder replays 200 days through the real services with a moving clock, so all history comes from the engine and not from hand written rows.

Scheduler (`routes/console.php`): invoice generation and payment retries hourly, reminders daily at 09:00. In production run `php artisan schedule:work` or a cron entry for `schedule:run`. Reminder and failure emails use the log mailer by default.

The stylesheet is built and committed (`public/css/app.css`). To rebuild after changing views: `npm install && npm run build`.

## Tests

```bash
php artisan test
```

65 feature tests cover: no invoice during a trial, invoice on trial end, idempotent generation (command run twice, crash recovery, database unique key), sequential numbering, catch-up, month-end anchoring, proration for upgrade, downgrade, interval change and declined payment, cancel at period end still billing and then stopping, cancel now, the dunning ladder to expiry, recovery, illegal transitions, reminder sent once, MRR, authorization, validation, themed error pages and the scheduler.

## Screenshots

See `docs/screenshots`.
