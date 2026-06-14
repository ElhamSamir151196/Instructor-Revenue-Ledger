<?php

namespace App\Services;

use App\Exceptions\AlreadyAllocatedException;
use App\Models\ConsumptionPoints;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RevenueAllocationService
{
    /**
     * Allocate subscription revenue to instructors for the given period.
     *
     * Safe to call multiple times — throws AlreadyAllocatedException if
     * instructor_earnings rows with calculated_at NOT NULL already exist.
     *
     * @param string $period  Format: 'YYYY-MM'
     *
     * @throws AlreadyAllocatedException
     */
    public function allocate(string $period): void
    {
        // ── STEP 1: Idempotency guard ─────────────────────────────────────────
        $alreadyAllocated = InstructorEarning::where('period', $period)
            ->whereNotNull('calculated_at')
            ->exists();

        if ($alreadyAllocated) {
            throw new AlreadyAllocatedException($period);
        }

        // ── STEP 2: Collect overlapping active subscriptions ──────────────────
        $firstDay = Carbon::parse("{$period}-01")->startOfDay();
        $lastDay  = $firstDay->copy()->endOfMonth()->endOfDay();

        $subscriptions = Subscription::with([
                'plan',
                'user.enrollments.course',
            ])
            ->where('status', 'active')
            ->where('starts_at', '<=', $lastDay)
            ->where('ends_at', '>=', $firstDay)
            ->get();

        // ── STEPS 3–9 inside a single transaction ─────────────────────────────
        DB::transaction(function () use ($subscriptions, $period) {

            // ── STEP 3: Generate consumption_points ───────────────────────────
            foreach ($subscriptions as $subscription) {
                // Gather active enrolled courses for this student
                $enrolledCourses = $subscription->user
                    ->enrollments
                    ->map(fn ($e) => $e->course)
                    ->filter(fn ($c) => $c !== null && $c->is_active);

                foreach ($enrolledCourses as $course) {
                    ConsumptionPoints::updateOrCreate(
                        [
                            'subscription_id' => $subscription->id,
                            'course_id'       => $course->id,
                            'period'          => $period,
                        ],
                        [
                            'points'          => $course->weight,
                            'weight_snapshot' => $course->weight,
                            'status'          => 'active',
                        ]
                    );
                }
            }

            // ── STEP 4: Calculate total instructor pool ────────────────────────
            $totalPoolCents = 0;

            foreach ($subscriptions as $subscription) {
                $totalPoolCents += intdiv(
                    $subscription->amount_paid_cents * $subscription->plan->instructor_share_pct,
                    100
                );
            }

            // ── STEP 5: Early-exit guard ──────────────────────────────────────
            $totalPoints = ConsumptionPoints::forPeriod($period)->active()->sum('points');

            if ($totalPoints === 0 || $totalPoolCents === 0) {
                Log::warning('RevenueAllocationService: nothing to allocate.', [
                    'period'           => $period,
                    'total_points'     => $totalPoints,
                    'total_pool_cents' => $totalPoolCents,
                ]);
                return;
            }

            // ── STEP 6: (points already loaded above) ────────────────────────

            // ── STEP 7: Per-instructor share ──────────────────────────────────
            /*
             * We join consumption_points → courses to group by instructor.
             * Returns: [instructor_id => total_points_for_that_instructor]
             */
            $instructorPoints = ConsumptionPoints::forPeriod($period)
                ->active()
                ->join('courses', 'courses.id', '=', 'consumption_points.course_id')
                ->select('courses.instructor_id', DB::raw('SUM(consumption_points.points) as total_points'))
                ->groupBy('courses.instructor_id')
                ->pluck('total_points', 'courses.instructor_id')   // keyed by instructor_id
                ->map(fn ($v) => (int) $v);

            $earningsMap     = [];   // instructor_id → earned_cents
            $sumEarned       = 0;
            $topInstructorId = null;
            $topPoints       = 0;

            foreach ($instructorPoints as $instructorId => $points) {
                $earned = intdiv($points * $totalPoolCents, $totalPoints);

                $earningsMap[$instructorId] = $earned;
                $sumEarned                 += $earned;

                if ($points > $topPoints) {
                    $topPoints       = $points;
                    $topInstructorId = $instructorId;
                }
            }

            // ── STEP 8: Rounding remainder → top instructor ───────────────────
            $remainder = $totalPoolCents - $sumEarned;

            if ($remainder !== 0 && $topInstructorId !== null) {
                $earningsMap[$topInstructorId] += $remainder;

                Log::info('RevenueAllocationService: rounding remainder applied.', [
                    'period'          => $period,
                    'remainder_cents' => $remainder,
                    'to_instructor'   => $topInstructorId,
                ]);
            }

            // ── STEP 9: Upsert instructor_earnings ────────────────────────────
            $now = now();

            foreach ($earningsMap as $instructorId => $earnedCents) {
                // Fetch existing row to preserve paid_cents
                $existing = InstructorEarning::where('instructor_id', $instructorId)
                    ->where('period', $period)
                    ->first();

                $paidCents = $existing?->paid_cents ?? 0;

                InstructorEarning::updateOrCreate(
                    [
                        'instructor_id' => $instructorId,
                        'period'        => $period,
                    ],
                    [
                        'earned_cents'     => $earnedCents,
                        'outstanding_cents' => max(0, $earnedCents - $paidCents),
                        'calculated_at'    => $now,
                    ]
                );
            }

            Log::info('RevenueAllocationService: allocation complete.', [
                'period'            => $period,
                'subscriptions'     => $subscriptions->count(),
                'total_pool_cents'  => $totalPoolCents,
                'total_points'      => $totalPoints,
                'instructors_paid'  => count($earningsMap),
            ]);
        }); // end DB::transaction
    }
}
