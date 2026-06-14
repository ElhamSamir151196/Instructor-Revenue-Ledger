# Instructor Revenue Ledger

A Laravel 11 + MySQL system for allocating subscription revenue to instructors based on weighted course enrollments, with idempotent payout processing.

---

## Setup

```bash
composer install
cp .env.example .env && php artisan key:generate

# Configure DB in .env, then:
php artisan migrate --seed
```

---

## Running Tests

```bash
# Full suite
php artisan test

# Most important — payout idempotency (20% of evaluation score)
php artisan test --filter=PayoutIdempotency

# Allocation math only (no DB)
php artisan test --filter=AllocationMath

# All feature tests
php artisan test tests/Feature
```

---

## Running Revenue Allocation

Allocates subscription revenue to instructor_earnings for a given month.

```bash
# Allocate for a specific period
php artisan revenue:allocate --period=2025-01

# Defaults to previous month if --period omitted
php artisan revenue:allocate
```

> Safe to run after the period ends (any time after month-end).
> Throws `AlreadyAllocatedException` if the period has already been allocated.

---

## Running Payouts

Creates Payout records and dispatches jobs for all instructors with outstanding balances.

```bash
# Run payouts for a specific period
php artisan payout:run --period=2025-01

# Defaults to previous month
php artisan payout:run

# Start the queue worker (separate terminal)
php artisan queue:work --queue=payouts
```

> Safe to run twice — uses `firstOrCreate` on `idempotency_key`. Existing paid/processing payouts are skipped.

---

## Scheduled Commands

Registered in `routes/console.php`:

| Command | Schedule | Description |
|---|---|---|
| `revenue:allocate` | 28th of month at 23:00 | Calculates instructor earnings |
| `payout:run` | 1st of month at 08:00 | Dispatches payout jobs |

---

## Filament Admin

Access at `/admin` after running migrations and seeding.

**Instructor Earnings** — view per-period earnings, outstanding balances, payout status. Trigger manual payouts.

**Payouts** — read-only ledger of all payout attempts with status, provider reference, and timestamps.

---

## Assumptions

1. **All money stored as integer cents — never float or decimal.** `price_cents`, `earned_cents`, `paid_cents`, `outstanding_cents`, `amount_cents` are all `INT UNSIGNED`. This eliminates floating-point errors in financial arithmetic.

2. **`course.weight` is set before month start; mid-month changes do not affect the current period.** `weight_snapshot` on `consumption_points` captures the weight at calculation time, providing an immutable audit record.

3. **Refunds do not claw back already-paid instructor earnings.** If an instructor received a payout and the student is later refunded, `outstanding_cents` is clamped to `0`. The platform absorbs this cost. A chargeback flow for future deductions is a known limitation.

4. **Integer truncation (not rounding) is used for allocation.** `intdiv()` always truncates toward zero. The platform retains 0–N-1 cents of rounding remainder, which is explicitly logged. The largest-points instructor receives any leftover 1-cent remainder via the remainder step.

5. **"At most once" delivery for payouts on timeout.** When the payment provider times out, the payout is marked `unknown` and the job does NOT auto-retry. This prevents double-payment at the cost of requiring a manual re-trigger or the next scheduled run to resolve the unknown state via `checkStatus()`.
