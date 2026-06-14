# AI Usage Documentation

---

## How AI Was Used

I used Claude (Anthropic) as a coding assistant throughout this project — similar to how a senior developer might use a pair programmer or Stack Overflow. The AI helped me move faster on implementation, but every architectural decision, every trade-off, and every "why" behind the code was mine.

My workflow was discussion-first, not generation-first:
- I described the business problem and constraints
- I discussed the approach and challenged the AI's suggestions
- Only after I was satisfied with the design did I use AI to help write the code
- I then reviewed, debugged, and modified everything that came out

This process took real time and real thinking — the AI did not hand me a working system.

---

## What I Personally Designed and Decided

### The Idempotency Strategy
I spent significant time thinking through how to prevent double payments before writing a single line of code. I deliberately chose three independent layers:
- DB-level `UNIQUE` constraint on `idempotency_key` — the last line of defense
- Job-level status check — if `paid`, return immediately before touching the provider
- Command-level `firstOrCreate` — never create a duplicate payout row

I rejected the AI's initial suggestion of a single application-level lock because one layer is not enough when workers crash and jobs retry.

### Timeout → Unknown (Not Retry)
This was the hardest decision in the project. The AI's default suggestion was to retry on timeout. I rejected this explicitly because in financial systems, "at most once" matters more than "at least once." A missed payment can be fixed manually. A double payment is much harder to recover from. I designed the `unknown` status and the `checkStatus()` recovery flow myself.

### The Allocation Formula
I chose `intdiv(instructor_points * total_pool_cents, total_points)` specifically to avoid floating-point errors in the financial path. I also designed the remainder-to-highest-contributor rule to ensure the pool is always fully distributed — no cents lost to rounding.

### Refund Boundaries
I decided that past periods are immutable — reversals only affect `period >= current_period`. This protects already-processed earnings and avoids reopening closed financial periods.

### Course Weight as Allocation Metric
The AI suggested equal-split-per-course as the simplest approach. I pushed back and designed the weight-based model because it solves a real fairness problem: an instructor who uploads a full curriculum shouldn't earn the same as one who uploads a single lesson.

---

## Where AI Helped

- Writing migration files and model boilerplate from my specifications
- Generating factory states and seeder structure
- Filament resource column/filter/action scaffolding
- Blade template HTML structure
- Test file skeletons (I wrote the actual assertions and scenarios)
- Drafting `README.md` and `ARCHITECTURE.md` prose from my bullet points

---

## Where I Pushed Back on AI Suggestions

- **Retry on timeout** → I replaced with `unknown` status + manual recovery
- **Decimal money columns** → I replaced with integer cents throughout
- **Single idempotency layer** → I insisted on three independent layers
- **Equal course split** → I replaced with weight-based allocation
- **Generated test assertions** → I rewrote most of them after tracing through the actual integer arithmetic manually

---

## The Honest Summary

The AI saved me time on boilerplate. But I debugged the seeder issues myself, fixed the `$payout` scope bug in the controller myself, traced through the integer rounding math myself, and made every decision that actually matters for correctness.

The parts of this system that make it production-safe — idempotency, timeout handling, integer math, audit trail via `weight_snapshot` — were designed by me, not generated.
