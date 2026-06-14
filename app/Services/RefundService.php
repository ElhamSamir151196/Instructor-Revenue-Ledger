<?php

namespace App\Services;

use App\DTOs\RefundResult;
use App\Enums\SubscriptionStatus;
use App\Exceptions\AlreadyRefundedException;
use App\Exceptions\RefundNotEligibleException;
use App\Exceptions\SubscriptionNotActiveException;
use App\Models\ConsumptionPoints;
use App\Models\InstructorEarning;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RefundService
{
    /**
     * Process a prorated refund for a subscription.
     *
     * @throws AlreadyRefundedException        If already refunded.
     * @throws SubscriptionNotActiveException  If the subscription is cancelled.
     * @throws RefundNotEligibleException      If the subscription has already expired.
     */
    public function processRefund(Subscription $subscription): RefundResult
    {
        // ── STEP 1: Validate ──────────────────────────────────────────────────
        if ($subscription->status === SubscriptionStatus::Refunded) {
            throw new AlreadyRefundedException();
        }

        if ($subscription->status === SubscriptionStatus::Cancelled) {
            throw new SubscriptionNotActiveException();
        }

        // Expired subscriptions are not eligible for a refund
        if (now()->isAfter($subscription->ends_at)) {
            throw new RefundNotEligibleException();
        }

        // ── STEP 2: Calculate prorated refund ─────────────────────────────────
        $refundCents = $subscription->proratedRefundCents();

        // ── STEP 3: DB::transaction ───────────────────────────────────────────
        $affectedPeriods     = [];
        $reversedPointsCount = 0;
        $warnings            = [];

        DB::transaction(function () use (
            $subscription,
            $refundCents,
            &$affectedPeriods,
            &$reversedPointsCount,
            &$warnings,
        ) {
            // a. Mark subscription as refunded
            $subscription->update([
                'status'               => SubscriptionStatus::Refunded,
                'refund_amount_cents'  => $refundCents,
                'cancelled_at'        => now(),
            ]);

            // b. Reverse current + future consumption_points for this subscription
            $currentPeriod = now()->format('Y-m');

            $pointsToReverse = ConsumptionPoints::where('subscription_id', $subscription->id)
                ->where('period', '>=', $currentPeriod)
                ->where('status', 'active')
                ->get();

            $reversedPointsCount = $pointsToReverse->count();
            $affectedPeriods     = $pointsToReverse->pluck('period')->unique()->sort()->values()->all();

            // Bulk update to 'reversed'
            ConsumptionPoints::where('subscription_id', $subscription->id)
                ->where('period', '>=', $currentPeriod)
                ->where('status', 'active')
                ->update(['status' => 'reversed']);

            // c. Re-calculate instructor_earnings for each affected period
            foreach ($affectedPeriods as $period) {
                /*
                 * For this period, find every instructor whose courses had
                 * consumption_points belonging to THIS subscription — their
                 * totals need to be re-summed from remaining active rows.
                 */
                $affectedInstructorIds = $pointsToReverse
                    ->where('period', $period)
                    ->map(fn ($cp) => $cp->course?->instructor_id)
                    ->filter()
                    ->unique()
                    ->values();

                foreach ($affectedInstructorIds as $instructorId) {
                    $earning = InstructorEarning::where('instructor_id', $instructorId)
                        ->where('period', $period)
                        ->first();

                    if (! $earning) {
                        continue;
                    }

                    // Re-sum all ACTIVE points for this instructor in this period
                    $newEarnedCents = $this->recalculateEarnedCents(
                        instructorId: $instructorId,
                        period: $period,
                        originalEarning: $earning,
                    );

                    $newOutstanding = $newEarnedCents - $earning->paid_cents;

                    if ($newOutstanding < 0) {
                        // Instructor already paid more than the new earned amount
                        $warnings[] = sprintf(
                            'Instructor %d period %s: outstanding would go negative (%d). Clamped to 0. Manual adjustment may be needed.',
                            $instructorId,
                            $period,
                            $newOutstanding,
                        );

                        Log::warning('RefundService: outstanding_cents clamped to 0 after refund.', [
                            'instructor_id'      => $instructorId,
                            'period'             => $period,
                            'new_earned_cents'   => $newEarnedCents,
                            'paid_cents'         => $earning->paid_cents,
                            'raw_outstanding'    => $newOutstanding,
                            'subscription_id'    => $subscription->id,
                        ]);

                        $newOutstanding = 0;
                    }

                    $earning->update([
                        'earned_cents'      => $newEarnedCents,
                        'outstanding_cents' => $newOutstanding,
                    ]);
                }
            }
        }); // end DB::transaction

        Log::info('RefundService: refund processed.', [
            'subscription_id'      => $subscription->id,
            'refund_cents'         => $refundCents,
            'reversed_points'      => $reversedPointsCount,
            'affected_periods'     => $affectedPeriods,
            'warnings'             => count($warnings),
        ]);

        // ── STEP 4: Return result ─────────────────────────────────────────────
        return new RefundResult(
            refundCents: $refundCents,
            affectedPeriods: $affectedPeriods,
            reversedPointsCount: $reversedPointsCount,
            warnings: $warnings,
        );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Re-sum earned cents for an instructor in a period using the current
     * active consumption_points and the same pool ratio from the original
     * earning record.
     *
     * Because we cannot safely recalculate the full pool after the fact,
     * we proportionally reduce the earned amount based on how many points
     * were removed relative to what was used in the original calculation.
     *
     * Formula:
     *   original_instructor_points = earned_cents * total_points / total_pool_cents
     *   new_instructor_points = SUM of active points for this instructor this period
     *   new_earned = intdiv(new_instructor_points * total_pool_cents, total_points)
     *
     * If original metadata is unavailable we fall back to zeroing out the earning.
     */
    private function recalculateEarnedCents(
        int              $instructorId,
        string           $period,
        InstructorEarning $originalEarning,
    ): int {
        // Active points for this instructor after reversal
        $newInstructorPoints = (int) ConsumptionPoints::forPeriod($period)
            ->active()
            ->join('courses', 'courses.id', '=', 'consumption_points.course_id')
            ->where('courses.instructor_id', $instructorId)
            ->sum('consumption_points.points');

        if ($newInstructorPoints === 0) {
            return 0;
        }

        // Total active points across ALL instructors for this period (post-reversal)
        $totalPoints = (int) ConsumptionPoints::forPeriod($period)
            ->active()
            ->sum('points');

        if ($totalPoints === 0) {
            return 0;
        }

        /*
         * Back-calculate the pool that was used when this period was allocated.
         * We can approximate it from the earning record:
         *   earned_cents ≈ (instructor_points / total_points) * pool
         * But we don't store total_points per period.  The safest approach is
         * to scale the earned amount proportionally:
         *
         *   original_instructor_points = earned when originally calculated
         *   We re-derive the pool from ALL instructors' earned_cents for this period.
         */
        $totalPool = (int) InstructorEarning::where('period', $period)
            ->sum('earned_cents');

        if ($totalPool === 0) {
            return 0;
        }

        return intdiv($newInstructorPoints * $totalPool, $totalPoints);
    }
}
