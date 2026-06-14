<?php

use App\Exceptions\AlreadyRefundedException;
use App\Exceptions\RefundNotEligibleException;
use App\Models\ConsumptionPoints;
use App\Models\InstructorEarning;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\RefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    require_once base_path('tests/Helpers.php');
});

function makeActiveSubscription(int $daysElapsed = 10, int $totalDays = 30, int $priceCents = 30000): Subscription
{
    $plan = Plan::factory()->create([
        'price_cents'          => $priceCents,
        'instructor_share_pct' => 70,
        'duration_days'        => $totalDays,
    ]);

    $student = \App\Models\User::factory()->student()->create();

    return Subscription::factory()->create([
        'user_id'           => $student->id,
        'plan_id'           => $plan->id,
        'status'            => 'active',
        'amount_paid_cents' => $priceCents,
        'starts_at'         => now()->subDays($daysElapsed),
        'ends_at'           => now()->subDays($daysElapsed)->addDays($totalDays - 1),
    ]);
}

it('calculates prorated refund correctly', function () {
    // 10 days elapsed out of 30 → 20 days remaining
    // refund = intdiv(30000 * 20, 30) = 20000
    $subscription = makeActiveSubscription(daysElapsed: 10, totalDays: 30, priceCents: 30000);

    $result = app(RefundService::class)->processRefund($subscription);

    expect($result->refundCents)->toBe(20000);
});

it('reverses active consumption_points for current and future periods only', function () {
    $subscription = makeActiveSubscription(daysElapsed: 5, totalDays: 30);

    $currentPeriod = now()->format('Y-m');
    $nextPeriod    = now()->addMonth()->format('Y-m');
    $lastPeriod    = now()->subMonth()->format('Y-m');

    ['course' => $course] = makeInstructor();

    // Past period point (should NOT be reversed)
    ConsumptionPoints::factory()->create([
        'subscription_id' => $subscription->id,
        'course_id'       => $course->id,
        'period'          => $lastPeriod,
        'status'          => 'active',
    ]);

    // Current period point (SHOULD be reversed)
    ConsumptionPoints::factory()->create([
        'subscription_id' => $subscription->id,
        'course_id'       => $course->id,
        'period'          => $currentPeriod,
        'status'          => 'active',
    ]);

    app(RefundService::class)->processRefund($subscription);

    // Past period untouched
    expect(
        ConsumptionPoints::where('subscription_id', $subscription->id)
            ->where('period', $lastPeriod)
            ->where('status', 'active')
            ->exists()
    )->toBeTrue();

    // Current period reversed
    expect(
        ConsumptionPoints::where('subscription_id', $subscription->id)
            ->where('period', $currentPeriod)
            ->where('status', 'reversed')
            ->exists()
    )->toBeTrue();
});

it('does not reduce outstanding_cents below zero when already paid', function () {
    $subscription = makeActiveSubscription(daysElapsed: 5, totalDays: 30);
    $currentPeriod = now()->format('Y-m');

    ['instructor' => $instructor, 'course' => $course] = makeInstructor();

    ConsumptionPoints::factory()->create([
        'subscription_id' => $subscription->id,
        'course_id'       => $course->id,
        'period'          => $currentPeriod,
        'status'          => 'active',
        'points'          => 50,
    ]);

    // Earning already fully paid
    InstructorEarning::factory()->create([
        'instructor_id'    => $instructor->id,
        'period'           => $currentPeriod,
        'earned_cents'     => 5000,
        'paid_cents'       => 5000,
        'outstanding_cents'=> 0,
        'calculated_at'    => now(),
    ]);

    $result = app(RefundService::class)->processRefund($subscription);

    $earning = InstructorEarning::where('instructor_id', $instructor->id)
        ->where('period', $currentPeriod)
        ->first();

    expect($earning->outstanding_cents)->toBeGreaterThanOrEqual(0);
    expect($result->warnings)->not->toBeEmpty();
});

it('throws AlreadyRefundedException on second refund attempt', function () {
    $subscription = makeActiveSubscription(daysElapsed: 5, totalDays: 30);

    app(RefundService::class)->processRefund($subscription);

    expect(fn () => app(RefundService::class)->processRefund($subscription))
        ->toThrow(AlreadyRefundedException::class);
});

it('throws RefundNotEligibleException if subscription already expired', function () {
    $plan = Plan::factory()->create([
        'price_cents'          => 10000,
        'instructor_share_pct' => 70,
        'duration_days'        => 30,
    ]);

    $student = \App\Models\User::factory()->student()->create();

    // Subscription ended in the past
    $subscription = Subscription::factory()->create([
        'user_id'           => $student->id,
        'plan_id'           => $plan->id,
        'status'            => 'active',
        'amount_paid_cents' => 10000,
        'starts_at'         => now()->subDays(60),
        'ends_at'           => now()->subDays(30),
    ]);

    expect(fn () => app(RefundService::class)->processRefund($subscription))
        ->toThrow(RefundNotEligibleException::class);
});

it('handles edge case of 0 days remaining — refund is 0 cents', function () {
    $plan = Plan::factory()->create([
        'price_cents'          => 10000,
        'instructor_share_pct' => 70,
        'duration_days'        => 30,
    ]);

    $student = \App\Models\User::factory()->student()->create();

    // Ends today — 0 days remaining
    $subscription = Subscription::factory()->create([
        'user_id'           => $student->id,
        'plan_id'           => $plan->id,
        'status'            => 'active',
        'amount_paid_cents' => 10000,
        'starts_at'         => now()->subDays(30),
        'ends_at'           => now(),
    ]);

    $result = app(RefundService::class)->processRefund($subscription);

    expect($result->refundCents)->toBe(0);
});
