<?php

namespace App\Console\Commands;

use App\Enums\PayoutStatus;
use App\Jobs\ProcessInstructorPayoutJob;
use App\Models\InstructorEarning;
use App\Models\Payout;
use App\Models\PayoutItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RunPayoutsCommand extends Command
{
    protected $signature = 'payout:run
        {--period= : Period in YYYY-MM format. Defaults to previous month.}';

    protected $description = 'Create payout records and dispatch payment jobs for all instructors with outstanding earnings.';

    public function handle(): int
    {
        // ── 1. Resolve period ─────────────────────────────────────────────────
        $period = $this->option('period') ?? now()->subMonth()->format('Y-m');

        if (! preg_match('/^\d{4}-\d{2}$/', $period)) {
            $this->error("Invalid period format [{$period}]. Expected YYYY-MM.");
            return self::FAILURE;
        }

        $this->info("Running payouts for period: {$period}");

        // ── 2. Load earnings with outstanding balance ─────────────────────────
        $earnings = InstructorEarning::with('instructor')
            ->where('period', $period)
            ->where('outstanding_cents', '>', 0)
            ->get();

        if ($earnings->isEmpty()) {
            $this->warn("No outstanding earnings found for period {$period}.");
            return self::SUCCESS;
        }

        $this->info("Found {$earnings->count()} instructor(s) with outstanding earnings.");

        // ── 3. Per-earning: create or find payout, dispatch job ───────────────
        $dispatched = 0;
        $skipped    = 0;

        foreach ($earnings as $earning) {
            $instructorId   = $earning->instructor_id;
            $idempotencyKey = "payout_{$instructorId}_{$period}";

            DB::transaction(function () use (
                $earning,
                $instructorId,
                $idempotencyKey,
                $period,
                &$dispatched,
                &$skipped,
            ) {
                // a. Find or create the payout row
                $payout = Payout::firstOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'instructor_id' => $instructorId,
                        'amount_cents'  => $earning->outstanding_cents,
                        'status'        => PayoutStatus::Pending,
                        'period'        => $period,
                    ]
                );

                // b. If freshly created, link a PayoutItem
                if ($payout->wasRecentlyCreated) {
                    PayoutItem::create([
                        'payout_id'    => $payout->id,
                        'earning_id'   => $earning->id,
                        'amount_cents' => $earning->outstanding_cents,
                    ]);
                }

                // c. Skip statuses that must never be re-dispatched
                $skipStatuses = [
                    PayoutStatus::Paid,
                    PayoutStatus::Processing,
                    PayoutStatus::Pending,
                ];

                if (! $payout->wasRecentlyCreated && in_array($payout->status, $skipStatuses)) {
                    $label = match ($payout->status) {
                        PayoutStatus::Paid        => 'skip-paid',
                        PayoutStatus::Processing  => 'skip-processing',
                        PayoutStatus::Pending     => 'skip-pending',
                        default                   => 'skip',
                    };

                    Log::info("RunPayoutsCommand: {$label}, skipping dispatch.", [
                        'payout_id'   => $payout->id,
                        'instructor'  => $instructorId,
                    ]);

                    $this->line("  [{$label}]     instructor #{$instructorId}  payout #{$payout->id}");
                    $skipped++;
                    return;
                }

                // d. Dispatch for: newly created (pending) OR retryable (failed / unknown)
                ProcessInstructorPayoutJob::dispatch($payout->id)->onQueue('payouts');

                $this->line("  [dispatched]      instructor #{$instructorId}  payout #{$payout->id}");
                $dispatched++;
            });
        }

        // ── 4. Summary ────────────────────────────────────────────────────────
        $this->info("Done. Dispatched: {$dispatched}  |  Skipped: {$skipped}");

        Log::info('RunPayoutsCommand: completed.', [
            'period'     => $period,
            'dispatched' => $dispatched,
            'skipped'    => $skipped,
        ]);

        return self::SUCCESS;
    }
}