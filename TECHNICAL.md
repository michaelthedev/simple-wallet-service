# Technical Explanation

I routed every balance change through one place, `WalletService`. It locks the wallet row (`SELECT … FOR UPDATE`), checks funds, updates the balance and writes an immutable history row, all in one database transaction. Keeping it in one place meant the rules for money only had to be right once.

Purchases and withdrawals share one status enum, `pending → success | failed`. They change status with a compare-and-set update (`… WHERE status = 'pending'`), so only one request can settle each one. I store money as integer kobo to avoid floating-point errors.

## 1. Supplier timeout

The debit is committed before the supplier is called, and the call runs outside the database transaction, so no lock is held while waiting on the network. On a timeout, or any unexpected supplier error, the purchase stays `pending` with a reason (`supplier_timeout`). **I never refund on a timeout**, because the supplier may still have delivered.

It is resolved by the supplier's status webhook, or by `purchases:requery`, which runs every 5 minutes and asks the supplier for the order's status. Both call the same `settle()` method:
- **success** completes the purchase
- **a confirmed failure** refunds the exact bonus and cash amounts, in the same transaction as the move to `failed`

A unique index allows only one refund row per purchase and balance, as a backstop if the code ever got it wrong.

**Improvements:** count requery attempts, and send orders still pending after N attempts to manual review.

## 2. Balance reconciliation

I considered a full double-entry ledger, but it felt like too much for this scope. Instead I went with a simpler version: an append-only history where every row records which balance it touched and the `balance_after`. It still lets every balance be rebuilt and checked.

**Detect.** A Postgres trigger rejects `UPDATE` and `DELETE` on the history, so it can be trusted. `php artisan wallet:reconcile` compares each wallet's stored balances with the signed sum of its history, and exits non-zero on any difference.

**Investigate.** Walk the wallet's history in order and find the first row whose `balance_after` doesn't follow from the row before. That row's source (deposit, purchase or withdrawal) and the provider's own records show what happened.

**Correct.** Never edit history rows. Post a new correcting entry with a reason, approved by a second person.

**Improvements:** schedule the reconcile command and alert on failure.

## 3. Security and fraud prevention

- **Unauthorized access.** Customer endpoints need Sanctum tokens. I chose Sanctum deliberately to keep scope small; in a real project I'd use a JWT library (for example `php-open-source-saver/jwt-auth`) with short-lived tokens. Webhooks need an HMAC-SHA512 signature over the raw body, compared in constant time.
- **Fraudulent requests.**
  - Money only comes in through signed provider webhooks, never from customer input.
  - A valid signature isn't enough: before applying a webhook, the queued job confirms the transaction with the provider's API and acts on what the provider confirms, not on what the webhook says.
  - Prices are checked against the supplier's catalogue on the server.
  - Bonus can never be withdrawn, and refunds go back to the original balance, so a deliberately failed purchase can't turn bonus into withdrawable cash.
- **Duplicate requests.** Deposits are unique per provider and provider reference. Purchases and withdrawals need an `Idempotency-Key`, unique per wallet. I tested concurrent duplicates with forked processes, not just sequential repeats.
- **Invalid amounts.** The `Amount` rule accepts only positive whole kobo, and the code checks balances before writing. Postgres CHECK constraints are the last line of defence: balance ≥ 0, and bonus part + cash part = amount. I used CHECK because Postgres has no unsigned integers, and in MySQL unsigned columns silently clamp to 0 in non-strict mode.

**Improvements:**
- rate limiting per token and IP
- webhook IP allow-lists
- account name checks on withdrawal destinations
- daily limits by customer tier
- a cap on deposit bonuses per customer per period, to stop deposit-and-withdraw cycling

## 4. Scope and improvements

**What I left out on purpose:**
- **Hold/settle balances.** Funds are debited at purchase time and refunded on failure, as the spec describes.
- **Request fingerprinting.** Reusing an idempotency key with a different body returns the original result.
- **Payout webhooks.** The mock payout settles immediately; a crashed payout call stays `pending` for manual review.
- **Bonus rules.** The spec doesn't say how bonuses are earned, so I added a simple, configurable deposit bonus. Deposit webhooks for unknown customers are logged, not credited.

**Improvements:**
- **One webhook URL per provider.** Many providers allow only one webhook URL, so events would be routed by the event name in the body or header instead of by path.
- **Status codes.** `422` is used for both validation and business failures (validation responses carry their field errors in `data`). Business failures could move to `400`, leaving `422` for validation only.
- **Configuration.** Demo values would move to an admin panel, and provider credentials to per-provider config.
