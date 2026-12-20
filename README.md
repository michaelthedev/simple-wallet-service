# Simple Wallet Service

A small wallet API built with Laravel 13 and PostgreSQL. Each customer has a wallet with separate **bonus** and **cash** balances. Customers fund it through a payment-provider webhook, spend it on digital products from an unreliable (mocked) supplier, and withdraw cash. Every balance change is recorded in an append-only wallet history.

Design decisions and trade-offs are in [TECHNICAL.md](TECHNICAL.md).

## Requirements

- PHP 8.3+ with `pdo_pgsql`, plus `pcntl` and `posix` for the concurrency tests
- Composer 2
- PostgreSQL 13+

## 1. Install dependencies

```bash
git clone https://github.com/michaelthedev/simple-wallet-service.git
cd simple-wallet-service
composer install
```

## 2. Configure environment variables

```bash
cp .env.example .env
php artisan key:generate
```

Set the database connection in `.env`:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=wallet_service
DB_USERNAME=postgres
DB_PASSWORD=
```

The remaining keys already have working defaults:

| Key | Purpose |
|---|---|
| `DEFAULT_SUPPLIER`, `DEFAULT_PAYOUT_PROVIDER` | Which provider from `config/providers.php` handles purchases and payouts (`mock`). |
| `DEMO_DEPOSIT_BONUS_MIN_DEPOSIT`, `DEMO_DEPOSIT_BONUS_AMOUNT` | Deposits of at least the minimum earn a bonus credit (kobo). |
| `DEMO_MOCK_PAYMENT_WEBHOOK_SECRET` | HMAC secret the mock payment provider signs deposit webhooks with. |
| `DEMO_MOCK_SUPPLIER_WEBHOOK_SECRET` | HMAC secret the mock supplier signs status webhooks with. |

Every demo value (bonus rule, mock secrets, the mock supplier's product catalogue and test numbers) lives in one file, `config/demo.php`. In production these would move to where they belong: business rules such as the deposit bonus into an admin panel, and each real provider's credentials into its own config file (for example `config/paystack.php`).

## 3. Create and migrate the database

```bash
createdb wallet_service
createdb wallet_service_test      # used by the test suite

php artisan migrate --seed
```

The seeder creates two customers, `michael@example.com` and `bola@example.com`, and prints a Sanctum API token for each. Keep a token for the examples below.

## 4. Run the application

Run each of these in its own terminal:

```bash
php artisan serve          # API on http://localhost:8000
php artisan queue:work     # processes webhooks and supplier requeries
php artisan schedule:work  # runs purchases:requery every 5 minutes
```

## 5. Run the tests

```bash
./vendor/bin/pest                                    # everything
./vendor/bin/pest --testsuite=Concurrency            # one suite: Unit, Feature or Concurrency
./vendor/bin/pest tests/Feature/PurchaseTest.php     # one file
./vendor/bin/pest --filter="refunds the exact amounts"   # tests whose name matches
```

The tests run against the real `wallet_service_test` PostgreSQL database, not SQLite, because they rely on row locks, CHECK constraints, unique indexes and a trigger.

| Suite | What it covers |
|---|---|
| `tests/Unit` | Status transitions, the `Amount` validation rule |
| `tests/Feature` | Every endpoint over HTTP, plus the database guards |
| `tests/Concurrency` | Forked processes racing on the same balance, idempotency key, refund and webhook |

## 6. Test the API endpoints

### Postman

Import `postman/simple-wallet-service.postman_collection.json`, then paste a seeded token into the `token` collection variable. Every scenario below is a ready request, and webhook requests sign their own body.

### Conventions

- **Base URL:** `http://localhost:8000/api`. Send `Accept: application/json`.
- **Amounts are integers in kobo.** `80000` is ₦800. Wallet and history responses also include a display string next to each amount, for example `"cash_balance_formatted": "₦800.00"`.
- **Authentication:** customer endpoints need `Authorization: Bearer <token>` (seeded tokens).
- **Idempotency:** purchases and withdrawals need an `Idempotency-Key` header. Repeating a key returns the original result and never charges again.
- **Responses** share one envelope: `{"success": bool, "message": string, "data": object|null}`.
- **Validation errors** return `422` with the field errors in `data`, keyed by field name.
- **Webhooks** must carry an `X-Signature` header: the HMAC-SHA512 of the raw request body, hex-encoded, using the matching `DEMO_MOCK_*_WEBHOOK_SECRET`.

### Deposit (payment provider webhook)

`POST /api/webhooks/payments/mock`, signed with `DEMO_MOCK_PAYMENT_WEBHOOK_SECRET`

```json
{
  "event": "charge.completed",
  "data": {
    "reference": "PAY-001",
    "amount": 1000000,
    "status": "success",
    "customer": { "email": "michael@example.com" }
  }
}
```

The signature is checked, then the notification is queued. The job confirms the transaction with the provider before crediting, and credits what the provider confirms. With `queue:work` running, the wallet gets ₦10,000 cash plus the ₦100 deposit bonus. Sending the same reference again is acknowledged, but nothing is credited a second time. A `status` other than `success` is ignored.

### Purchase

`POST /api/purchases` with `Authorization` and `Idempotency-Key`

```json
{ "product_code": "airtime-mtn", "amount": 80000, "recipient": "08031234567" }
```

Products are listed in `config/demo.php` under `mock_supplier.products`: `airtime-mtn`, `airtime-airtel`, `data-mtn-1gb`, `data-mtn-5gb`, `electricity-ikedc-prepaid`. The recipient decides the mock supplier's outcome:

| Recipient | Supplier outcome | API response |
|---|---|---|
| any other number | Success | `201`, status `success` |
| `08000000001` | Failure | `422`, status `failed`, exact bonus/cash amounts refunded |
| `08000000002` | Timeout | `202`, status `pending`, reason `supplier_timeout`, **no refund** |
| `08000000003` | Pending | `202`, status `pending`, reason `supplier_pending` |

A timed-out order is delivered on the mock's side. `php artisan purchases:requery` (or the scheduler) asks the supplier, and the purchase settles as `success`.

### Supplier status update (supplier webhook)

`POST /api/webhooks/suppliers/mock`, signed with `DEMO_MOCK_SUPPLIER_WEBHOOK_SECRET`

```json
{ "data": { "reference": "<purchase reference>", "status": "failed", "message": "Network declined" } }
```

`status` can be `success`, `failed` or `pending`. A failure refunds the purchase once. Updates for a purchase that is already final are ignored.

### Withdrawal

`POST /api/withdrawals` with `Authorization` and `Idempotency-Key`

```json
{ "amount": 30000, "bank_code": "058", "account_number": "0123456789" }
```

Only the cash balance can be withdrawn. Account `0000000001` makes the mock payout fail, and the amount is returned to cash.

### Balances and history

- `GET /api/wallet`: cash and bonus balances.
- `GET /api/wallet/transactions`: wallet history, newest first, 20 per page (`?page=2`). Each row has its reference, type, direction, balance affected (cash or bonus), amount, balance after, status, description, source reference and time.

## Artisan commands

| Command | Purpose |
|---|---|
| `php artisan purchases:requery` | Queue a status check for purchases pending for more than 2 minutes (scheduled every 5 minutes). |
| `php artisan wallet:reconcile` | Report wallets whose stored balances differ from the sum of their history. Exits non-zero on any mismatch. |

## Dependencies

| Package | Why |
|---|---|
| `laravel/sanctum` | API token authentication (see TECHNICAL.md for why not JWT). |
| `pestphp/pest` (dev) | Test runner. |
| `itsgoingd/clockwork` (dev) | Request profiling in local development. Not installed with `composer install --no-dev`. |
