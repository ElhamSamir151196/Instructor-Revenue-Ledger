<?php

namespace Database\Seeders;

use App\Models\ConsumptionPoints;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\Payout;
use App\Models\PayoutItem;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Enums\SubscriptionStatus;
use App\Enums\ConsumptionStatus;
use App\Enums\PayoutStatus;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $plans = Plan::all();
        $lastPeriod    = now()->subMonth()->format('Y-m');
        $currentPeriod = now()->format('Y-m');

        // ═══════════════════════════════════════
        // 1. Create 3 instructors with 2–4 courses
        // ═══════════════════════════════════════
        $instructors = collect();
        for ($i = 0; $i < 3; $i++) {
            $user = User::factory()->instructor()->create();
            $instructor = Instructor::factory()->create([
                'user_id' => $user->id,
                'name'    => $user->name,
                'email'   => $user->email,
            ]);
            $courseCount = rand(2, 4);
            Course::factory($courseCount)->create([
                'instructor_id' => $instructor->id,
            ]);
            $instructors->push($instructor);
        }

        $allCourses = Course::all();

        // ═══════════════════════════════════════
        // 2. Create 20 students with subscriptions
        // ═══════════════════════════════════════
        $students = User::factory(20)->student()->create();

        foreach ($students as $student) {
            $plan = $plans->random();

            $sub = Subscription::create([
                'user_id'           => $student->id,
                'plan_id'           => $plan->id,
                'status'            => SubscriptionStatus::Active,
                'amount_paid_cents' => $plan->price_cents,
                'starts_at'         => now()->subDays(15),
                'ends_at'           => now()->addDays(15),
            ]);

            // 3–6 random courses
            $courses = $allCourses->random(rand(3, min(6, $allCourses->count())));

            foreach ($courses as $course) {
                Enrollment::firstOrCreate(
                    ['user_id' => $student->id, 'course_id' => $course->id],
                    ['enrolled_at' => now()->subDays(rand(1, 20))]
                );

                // Consumption points for last 2 months
                foreach ([$lastPeriod, $currentPeriod] as $period) {
                    ConsumptionPoints::firstOrCreate(
                        [
                            'subscription_id' => $sub->id,
                            'course_id'       => $course->id,
                            'period'          => $period,
                        ],
                        [
                            'points'          => $course->weight,
                            'weight_snapshot' => $course->weight,
                            'status'          => ConsumptionStatus::Active,
                        ]
                    );
                }
            }
        }

        // ═══════════════════════════════════════
        // 3. Create instructor_earnings for last month
        //    with REAL outstanding balances
        // ═══════════════════════════════════════
        $earnedAmounts = [50000, 35000, 25000]; // مبالغ مختلفة للـ demo

        foreach ($instructors as $i => $instructor) {
            $earned = $earnedAmounts[$i] ?? rand(15000, 80000);

            InstructorEarning::firstOrCreate(
                [
                    'instructor_id' => $instructor->id,
                    'period'        => $lastPeriod,
                ],
                [
                    'earned_cents'      => $earned,
                    'paid_cents'        => 0,
                    'outstanding_cents' => $earned,
                    'calculated_at'     => now(),
                ]
            );
        }

        // ═══════════════════════════════════════
        // 4. Demo payouts: paid / pending / unknown
        //    كل واحد على instructor مختلف
        // ═══════════════════════════════════════
        $demoStatuses = [
            PayoutStatus::Paid,
            PayoutStatus::Pending,
            PayoutStatus::Unknown,
        ];

        foreach ($instructors->take(3) as $i => $instructor) {
            $earning = InstructorEarning::where('instructor_id', $instructor->id)
                ->where('period', $lastPeriod)
                ->first();

            if (!$earning) continue;

            $status = $demoStatuses[$i];

            // لو paid → الـ earning اتدفع فعلاً
            $paidCents = $status === PayoutStatus::Paid ? $earning->earned_cents : 0;
            $outstanding = $earning->earned_cents - $paidCents;

            // حدّثي الـ earning بناءً على حالة الـ payout
            $earning->update([
                'paid_cents'        => $paidCents,
                'outstanding_cents' => $outstanding,
            ]);

            $idempotencyKey = "payout_{$instructor->id}_{$lastPeriod}";

            // امنعي الـ duplicate
            $payout = Payout::firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'instructor_id' => $instructor->id,
                    'amount_cents'  => $earning->earned_cents,
                    'status'        => $status,
                    'period'        => $lastPeriod,
                    'initiated_at'  => now()->subDay(),
                    'confirmed_at'  => $status === PayoutStatus::Paid ? now() : null,
                    'provider_ref'  => $status === PayoutStatus::Paid
                        ? 'mock_ref_' . uniqid()
                        : null,
                ]
            );

            PayoutItem::firstOrCreate(
                [
                    'payout_id'  => $payout->id,
                    'earning_id' => $earning->id,
                ],
                ['amount_cents' => $earning->earned_cents]
            );
        }

        // ═══════════════════════════════════════
        // 5. earnings للـ current month (outstanding)
        //    عشان نقدر نجرب payout:run --period=current
        // ═══════════════════════════════════════
        foreach ($instructors as $instructor) {
            InstructorEarning::firstOrCreate(
                [
                    'instructor_id' => $instructor->id,
                    'period'        => $currentPeriod,
                ],
                [
                    'earned_cents'      => rand(10000, 60000),
                    'paid_cents'        => 0,
                    'outstanding_cents' => rand(10000, 60000),
                    'calculated_at'     => now(),
                ]
            );
        }

        $this->command->info('✅ DemoSeeder done:');
        $this->command->info('   - 3 instructors with courses');
        $this->command->info('   - 20 students with subscriptions & enrollments');
        $this->command->info('   - Earnings for: ' . $lastPeriod . ' (paid/pending/unknown demo)');
        $this->command->info('   - Earnings for: ' . $currentPeriod . ' (all outstanding — ready to test payout:run)');
        $this->command->info('');
        $this->command->info('🧪 Test commands:');
        $this->command->info('   php artisan payout:run --period=' . $currentPeriod);
        $this->command->info('   php artisan payout:run --period=' . $currentPeriod . '  ← run again to test idempotency');
    }
}
