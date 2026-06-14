# Instructor Revenue Ledger — Architecture Documentation

---

## Revenue Allocation Strategy

### Why enrollment × course_weight?

Each student who subscribes gains access to the entire course catalog. The challenge is fairly distributing that subscription revenue among multiple instructors. Using raw enrollment counts alone would be unfair: a 3-hour deep-dive course and a 5-minute intro clip would earn equally, which misrepresents value.

`course.weight` (0–100, set by admin) allows the platform to encode qualitative value: longer, more comprehensive, or higher-quality courses get higher weights. An instructor who builds a 40-hour bootcamp earns more of the pool than someone with a single short video — proportionally to the importance assigned to their work.

**Formula per instructor:**
```
earned_cents = intdiv(instructor_points * total_pool_cents, total_points)
```
where `instructor_points = SUM(consumption_points.points)` for all their active courses in that period.

### Why integer weights (0–100), not floats?

Floating-point arithmetic is non-deterministic at scale: `0.1 + 0.2 ≠ 0.3` in IEEE 754. In financial systems, even a 1-cent discrepancy compounded over 100,000 payouts is a serious problem. Integer weights in range 0–100 give sufficient precision for proportional allocation while keeping all math in integer space via `intdiv()`.

### Why are consumption_points stored, not computed on the fly?

Three reasons:
1. **Audit trail**: If a dispute arises about March 2025's earnings, we need a frozen snapshot of what points existed then — not a recomputed value that may differ because courses changed.
2. **Reversals**: Refunds need to flip specific consumption_points rows to `reversed` status. You cannot reverse a computed value.
3. **Performance**: Summing pre-computed integer columns is O(n) over an indexed table; re-deriving from enrollments × course weights with filtering would be far more expensive.

`weight_snapshot` captures `course.weight` at calculation time, so future weight changes don't retroactively alter past period snapshots.

### Rounding remainder strategy

Integer truncation means `SUM(earned_cents)` will usually be 1–2 cents less than `total_pool_cents`. The remainder is added to the instructor with the **highest instructor_points** (breaking ties by first encountered). This means:

- The platform never silently pockets fractions of a cent.
- The instructor with most contribution absorbs the rounding — a fair convention.
- The remainder is logged for audit.

---

## Idempotency — Three Layers

Financial operations are only safe when they can be run twice without side effects. This system enforces idempotency at three independent layers:

### Layer 1: Database Unique Constraint (Last Line of Defense)

```sql
UNIQUE(idempotency_key)   -- on payouts table
-- key format: "payout_{instructor_id}_{period}"
```

Even if all application logic fails, the DB will reject a duplicate insert with a constraint violation. This is the final safety net.

### Layer 2: Job Reads payout.status Before Any Action

`ProcessInstructorPayoutJob::handle()` begins by loading the payout **with a row-level lock** (`lockForUpdate`), then immediately checks status:

| Status | Action |
|---|---|
| `paid` | Log "already paid" and `return` immediately. Provider never called. |
| `failed` | Log "terminal failure" and `return`. |
| `processing` | Call `recoverProcessingPayout()` to check provider, not re-pay. |
| `unknown` | Log "needs manual review" and `return`. |

This means even if the job is dispatched twice simultaneously, the second execution will see `paid` and exit before touching the provider or any financial records.

### Layer 3: Command Uses firstOrCreate Before Dispatching

`RunPayoutsCommand` uses:
```php
Payout::firstOrCreate(['idempotency_key' => $key], [...])
```

This guarantees only **one** Payout row is ever created per `instructor_id + period`. The command is safe to run multiple times — subsequent runs find the existing payout, check its status, and skip dispatching if it's already `paid` or `processing`.

---

## Provider Timeout → Unknown State

### The Problem

When we call the payment provider and the network times out, we face a dilemma:
- Did the money move? We don't know.
- If we **auto-retry**, we risk double-paying the instructor.
- If we **mark as failed**, we might leave the instructor unpaid when money did move.

### Our Approach: "At Most Once" via Unknown State

On timeout:
1. The exception is **caught and swallowed** — it does NOT propagate, so the job queue does not auto-retry.
2. The payout is marked `unknown`.
3. `paid_cents` is NOT incremented. The instructor's outstanding balance remains.

On the next `payout:run` (or manual retry), `recoverProcessingPayout()` calls `checkStatus()` on the provider to determine the actual outcome before taking any action.

### Why "at most once" for money?

```
"At most once" may miss a payment — fixable by re-triggering manually.
"At least once" may double-pay  — not fixable without a painful chargeback process.
```

For financial disbursement, we choose the reversible failure mode. A missed payout can be re-queued; a double-payment requires chargeback, customer service, and potentially trust damage.

---

## Refund Design

### Proration Formula

```php
$daysRemaining = max(0, $this->ends_at->diffInDays(now()));
$totalDays     = $this->starts_at->diffInDays($this->ends_at);
$refundCents   = $totalDays > 0
    ? intdiv($this->amount_paid_cents * $daysRemaining, $totalDays)
    : 0;
```

Integer math only. `intdiv` truncates — the platform retains the fractional cent rather than overpaying.

### Why only reverse future/current periods?

Past periods represent completed work: instructors have already earned and (potentially) been paid for delivering value in those months. Reversing past consumption_points would:

1. Retroactively reduce instructor earnings they may have already received.
2. Require complex clawback logic with the payment provider.
3. Violate the implicit contract that past-period payouts are settled.

**Only `period >= now()->format('Y-m')`** consumption_points are reversed.

### Limitation: Cannot Claw Back Already-Paid Earnings

If a student is refunded in a period where the instructor was already paid, `outstanding_cents` is clamped to `0` (never negative), and a warning is added to the `RefundResult`. The platform absorbs this cost.

**Production fix**: A chargeback flow that creates a negative `InstructorEarning` row for the next period, effectively deducting the amount from the instructor's next payout.

---

## Scaling Considerations (500k Subscriptions)

### Current limitations at scale

| Bottleneck | Problem | Fix |
|---|---|---|
| `allocate()` runs in a single transaction | At 500k subscriptions, the transaction holds locks for minutes | Chunk by instructor or date range; use DB cursor |
| `payout:run` dispatches all jobs at once | 500k jobs flood the queue, hitting provider rate limits | Use job batching with `Bus::batch()`, add rate limiting middleware |
| `consumption_points` grows unbounded | 500k × 12 months × avg. 5 courses = 30M rows/year | Monthly archiving to cold storage; partition by `period` |
| `instructor_earnings` joins | Each Filament page load can trigger N+1 queries | Eager load in resource, add composite indexes |

### Recommended index additions at scale

```sql
CREATE INDEX idx_cp_period_status ON consumption_points(period, status);
CREATE INDEX idx_ie_instructor_period ON instructor_earnings(instructor_id, period);
CREATE INDEX idx_payouts_instructor_period ON payouts(instructor_id, period, status);
```

---

## Senior Bonus: Plan Upgrade Mid-Term

**Scenario**: A student on monthly (EGP 99) upgrades to annual (EGP 799) on day 15 of a 30-day cycle.

### Correct Handling

1. **Calculate unused credit**: `intdiv(9900 * 15, 30) = 4950 cents` (15 days remaining on old plan)
2. **New subscription**: created today at `(79900 - 4950) = 74950 cents` effective price; `starts_at = today`, `ends_at = today + 364 days`
3. **Old subscription**: status → `cancelled`; `cancelled_at = now()`
4. **Past consumption_points** (old subscription, past periods): remain valid and unchanged — those enrollments happened.
5. **Current month consumption_points**: The current period will pick up the **new subscription** for the remainder of the month, with the **new plan's instructor_share_pct**.
6. **No double-counting**: `subscription_id` is the foreign key on `consumption_points`. Old and new subscriptions are separate rows with separate IDs. The allocation query filters by `status = active`, so the cancelled old subscription won't generate new points.

### Why this is clean

The data model naturally handles upgrades because subscriptions are separate, immutable records once cancelled. No special upgrade logic is needed in `RevenueAllocationService` — it just sees a different active subscription for the same user in the new period.
