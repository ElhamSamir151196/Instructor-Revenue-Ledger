<?php

use App\Exceptions\AlreadyAllocatedException;
use App\Models\ConsumptionPoints;
use App\Models\InstructorEarning;
use App\Models\Plan;
use App\Services\RevenueAllocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    require_once base_path('tests/Helpers.php');
});

it('allocates correct shares based on weight and enrollments', function () {
    $plan = Plan::factory()->create([
        'price_cents'           => 10000, // 100 EGP
        'instructor_share_pct'  => 70,
        'duration_days'         => 30,
    ]);

    ['instructor' => $instructorA, 'course' => $courseA] = makeInstructor(weight: 70);
    ['instructor' => $instructorB, 'course' => $courseB] = makeInstructor(weight: 30);

    makeStudentSubscribed($plan, $courseA, $courseB);

    $period = now()->format('Y-m');

    app(RevenueAllocationService::class)->allocate($period);

    $earningA = InstructorEarning::where('instructor_id', $instructorA->id)->where('period', $period)->first();
    $earningB = InstructorEarning::where('instructor_id', $instructorB->id)->where('period', $period)->first();

    // Pool = intdiv(10000 * 70, 100) = 7000
    // Total points = 70 + 30 = 100
    // A share = intdiv(70 * 7000, 100) = 4900
    // B share = intdiv(30 * 7000, 100) = 2100
    expect($earningA->earned_cents)->toBe(4900);
    expect($earningB->earned_cents)->toBe(2100);
});

it('is idempotent — second allocate call throws AlreadyAllocatedException and creates no duplicate rows', function () {
    $plan = Plan::factory()->create([
        'price_cents'          => 10000,
        'instructor_share_pct' => 70,
        'duration_days'        => 30,
    ]);

    ['course' => $course] = makeInstructor(weight: 50);
    makeStudentSubscribed($plan, $course);

    $period = now()->format('Y-m');

    app(RevenueAllocationService::class)->allocate($period);

    $countBefore = InstructorEarning::where('period', $period)->count();

    expect(fn () => app(RevenueAllocationService::class)->allocate($period))
        ->toThrow(AlreadyAllocatedException::class);

    $countAfter = InstructorEarning::where('period', $period)->count();
    expect($countAfter)->toBe($countBefore);
});

it('gives rounding remainder to highest-points instructor', function () {
    $plan = Plan::factory()->create([
        'price_cents'          => 10000,
        'instructor_share_pct' => 100,
        'duration_days'        => 30,
    ]);

    // 3 instructors with equal weight but pool won't divide evenly
    // pool = 10000, total points = 3 × 50 = 150
    // each gets intdiv(50 * 10000, 150) = 3333 → total = 9999
    // remainder = 1 → goes to the highest-points instructor (all equal, first one wins)
    ['instructor' => $i1, 'course' => $c1] = makeInstructor(weight: 50);
    ['instructor' => $i2, 'course' => $c2] = makeInstructor(weight: 50);
    ['instructor' => $i3, 'course' => $c3] = makeInstructor(weight: 50);

    makeStudentSubscribed($plan, $c1, $c2, $c3);

    $period = now()->format('Y-m');
    app(RevenueAllocationService::class)->allocate($period);

    $earnings = InstructorEarning::where('period', $period)->pluck('earned_cents');
    $total = $earnings->sum();

    expect($total)->toBe(10000); // no money lost
    expect($earnings->filter(fn ($v) => $v === 3334)->count())->toBe(1); // exactly one got the remainder
    expect($earnings->filter(fn ($v) => $v === 3333)->count())->toBe(2);
});

it('returns early when no enrollments exist (total_points = 0)', function () {
    $plan = Plan::factory()->create([
        'price_cents'          => 10000,
        'instructor_share_pct' => 70,
        'duration_days'        => 30,
    ]);

    // Create instructor with course but no enrollments
    makeInstructor(weight: 50);

    $period = now()->format('Y-m');

    // Should not throw — just log warning and return
    app(RevenueAllocationService::class)->allocate($period);

    expect(InstructorEarning::where('period', $period)->count())->toBe(0);
});

it('skips inactive courses', function () {
    $plan = Plan::factory()->create([
        'price_cents'          => 10000,
        'instructor_share_pct' => 70,
        'duration_days'        => 30,
    ]);

    ['instructor' => $instructor, 'course' => $activeCourse] = makeInstructor(weight: 50);

    // Add an inactive course to same instructor
    $inactiveCourse = \App\Models\Course::factory()->create([
        'instructor_id' => $instructor->id,
        'weight'        => 80,
        'is_active'     => false,
    ]);

    $student = \App\Models\User::factory()->student()->create();
    $sub = \App\Models\Subscription::factory()->create([
        'user_id'           => $student->id,
        'plan_id'           => $plan->id,
        'status'            => 'active',
        'amount_paid_cents' => $plan->price_cents,
        'starts_at'         => now()->startOfMonth(),
        'ends_at'           => now()->startOfMonth()->addDays(29),
    ]);

    \App\Models\Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $activeCourse->id]);
    \App\Models\Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $inactiveCourse->id]);

    $period = now()->format('Y-m');
    app(RevenueAllocationService::class)->allocate($period);

    // Only active course consumption_points should exist
    expect(ConsumptionPoints::where('course_id', $inactiveCourse->id)->count())->toBe(0);
    expect(ConsumptionPoints::where('course_id', $activeCourse->id)->count())->toBe(1);
});

it('handles single instructor getting 100% of pool', function () {
    $plan = Plan::factory()->create([
        'price_cents'          => 50000,
        'instructor_share_pct' => 70,
        'duration_days'        => 30,
    ]);

    ['instructor' => $instructor, 'course' => $course] = makeInstructor(weight: 100);
    makeStudentSubscribed($plan, $course);

    $period = now()->format('Y-m');
    app(RevenueAllocationService::class)->allocate($period);

    $earning = InstructorEarning::where('instructor_id', $instructor->id)->where('period', $period)->first();

    // Pool = intdiv(50000 * 70, 100) = 35000
    // 100% goes to single instructor
    expect($earning->earned_cents)->toBe(35000);
    expect($earning->outstanding_cents)->toBe(35000);
});
