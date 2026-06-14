# AI Usage Documentation

This document honestly describes how AI assistance was used during this project.

---

## How AI Was Used

This project was built using a structured, prompt-driven workflow with Claude (Anthropic). Three carefully designed prompts drove each phase:

- **Prompt 1**: Generated all migrations, models, factories, and seeders from a detailed specification.
- **Prompt 2**: Generated services, the mock payment provider, the payout job, and artisan commands.
- **Prompt 3**: Generated tests, Filament resources, documentation, and final configuration.

Each prompt was written with precise business constraints already designed by the developer — the AI generated boilerplate and code structure from those constraints, but the underlying design decisions were human-authored.

---

## What Was Personally Designed (Not AI-Generated)

### Idempotency Strategy
The three-layer idempotency design was deliberately architected before prompting:
- **DB unique constraint** as last-resort safety
- **Job status guard** as application-layer protection
- **`firstOrCreate` in command** to prevent duplicate row creation

This isn't a pattern AI invented — it's a deliberate choice reflecting how financial systems handle "exactly once" semantics.

### Allocation Formula
The `intdiv(instructor_points * total_pool_cents, total_points)` formula was chosen specifically to avoid integer overflow and floating-point errors. The remainder-to-highest-contributor strategy was designed to ensure perfect conservation of the pool (no money lost to rounding).

### Unknown State on Timeout
The decision to mark payouts `unknown` rather than auto-retrying on timeout — and the reasoning behind "at most once for money" — was a deliberate trade-off decision, not a default AI suggestion.

### Refund Boundary: Only Reverse Current + Future Periods
The rule that past periods are immutable (reversals only affect `period >= current`) was an explicit design decision to protect already-processed earnings.

---

## What AI Generated

- Class skeletons, method signatures, and property declarations from specs
- Filament column/filter/action boilerplate
- Blade template HTML/Tailwind structure
- PHPDoc and inline comments
- The `README.md` structure and command examples
- Parts of `ARCHITECTURE.md` prose (based on developer-specified bullet points)

---

## What Was Modified After AI Generation

- Test assertions were tuned after tracing through exact integer arithmetic (e.g. the 3-instructor remainder test)
- `recoverProcessingPayout()` logic was refined to correctly handle the `pending` → allow retry case
- The Filament `trigger_payout` action was extended with a double-dispatch safety check not in the original spec
- Factory state definitions were adjusted to match exact enum backing values

---

## What Makes This Solution Different From Generic Output

1. **True idempotency at three independent layers** — most AI-generated solutions implement one.
2. **Timeout → Unknown, not Timeout → Retry** — the "at most once" reasoning is explicit and documented.
3. **Integer-only math throughout** — no `decimal` columns, no `round()` calls, no floats anywhere in the financial path.
4. **Audit-first consumption_points design** — storing `weight_snapshot` alongside `points` enables period reconstruction even if weights change later.
5. **Test helpers that model real business scenarios** — `makeInstructor()` and `makeStudentSubscribed()` make test intent readable, not just technically correct.
