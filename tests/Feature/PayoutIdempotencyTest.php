<?php

use App\Console\Commands\RunPayoutsCommand;
use App\Jobs\ProcessInstructorPayoutJob;
use App\Models\InstructorEarning;
use App\Models\Payout;
use App\Models\PayoutItem;
use App\Services\PaymentProvider\MockPaymentProvider;
use App\Services\RevenueAllocationService;
use App\Contracts\PaymentProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    require_once base_path('tests/Helpers.php');
    // Bind a fresh MockPaymentProvider for each test (no random behavior)
    app()->bind(PaymentProviderInterface::class, fn () => new MockPaymentProvider('success'));
});

// ─── Helper ───────────────────────────────────────────────────────────────────

function setupEarning(string $period = null): InstructorEarning
{
    $period ??= now()->subMonth()->format('Y-m');

    ['instructor' => $instructor] = makeInstructor(weight: 50);

    return InstructorEarning::factory()->create([
        'instructor_id'    => $instructor->id,
        'period'           => $period,
        'earned_cents'     => 5000,
        'paid_cents'       => 0,
        'outstanding_cents'=> 5000,
        'calculated_at'    => now(),
    ]);
}

// ─── Tests ────────────────────────────────────────────────────────────────────

it('never double-pays when RunPayoutsCommand runs twice', function () {
    $period = now()->subMonth()->format('Y-m');
    $earning = setupEarning($period);

    // Override with forced-success provider
    app()->bind(PaymentProviderInterface::class, fn () => new MockPaymentProvider('success'));

    // Run command twice
    Artisan::call('payout:run', ['--period' => $period]);
    Artisan::call('payout:run', ['--period' => $period]);

    $earning->refresh();

    // paid_cents should not be doubled
    expect($earning->paid_cents)->toBeLessThanOrEqual($earning->earned_cents);

    // Only ONE Payout row per instructor per period
    $payoutCount = Payout::where('instructor_id', $earning->instructor_id)
        ->where('period', $period)
        ->count();
    expect($payoutCount)->toBe(1);
});

it('never double-pays when job is dispatched twice for same payout_id', function () {
    $period = now()->subMonth()->format('Y-m');
    $earning = setupEarning($period);

    // Create payout manually
    $payout = Payout::factory()->create([
        'instructor_id'   => $earning->instructor_id,
        'period'          => $period,
        'amount_cents'    => $earning->outstanding_cents,
        'status'          => 'pending',
        'idempotency_key' => "payout_{$earning->instructor_id}_{$period}",
    ]);

    PayoutItem::create([
        'payout_id'   => $payout->id,
        'earning_id'  => $earning->id,
        'amount_cents'=> $earning->outstanding_cents,
    ]);

    $providerMock = Mockery::mock(MockPaymentProvider::class)->makePartial();
    $providerMock->__construct('success');
    $providerMock->shouldReceive('pay')->once()->andReturn(
        new \App\Services\PaymentProvider\PaymentResponse(true, 'mock_ref_test', null)
    );
    app()->instance(PaymentProviderInterface::class, $providerMock);

    // Dispatch twice synchronously
    ProcessInstructorPayoutJob::dispatchSync($payout->id);
    ProcessInstructorPayoutJob::dispatchSync($payout->id);

    expect($payout->fresh()->status->value)->toBe('paid');

    $earning->refresh();
    expect($earning->paid_cents)->toBe(5000);       // paid exactly once
    expect($earning->outstanding_cents)->toBe(0);
});

it('marks payout as unknown on timeout and does not propagate exception', function () {
    $period = now()->subMonth()->format('Y-m');
    $earning = setupEarning($period);

    app()->bind(PaymentProviderInterface::class, fn () => new MockPaymentProvider('timeout'));

    $payout = Payout::factory()->create([
        'instructor_id'   => $earning->instructor_id,
        'period'          => $period,
        'amount_cents'    => $earning->outstanding_cents,
        'status'          => 'pending',
        'idempotency_key' => "payout_{$earning->instructor_id}_{$period}",
    ]);

    PayoutItem::create([
        'payout_id'   => $payout->id,
        'earning_id'  => $earning->id,
        'amount_cents'=> $earning->outstanding_cents,
    ]);

    // Must NOT throw
    expect(fn () => ProcessInstructorPayoutJob::dispatchSync($payout->id))->not->toThrow(\Throwable::class);

    expect($payout->fresh()->status->value)->toBe('unknown');
    expect($earning->fresh()->paid_cents)->toBe(0);
});

it('recovers correctly when job retries after crash in processing state', function () {
    $period = now()->subMonth()->format('Y-m');
    $earning = setupEarning($period);

    // Manually set payout to 'processing' (simulates crash mid-run)
    $payout = Payout::factory()->create([
        'instructor_id'   => $earning->instructor_id,
        'period'          => $period,
        'amount_cents'    => $earning->outstanding_cents,
        'status'          => 'processing',
        'idempotency_key' => "payout_{$earning->instructor_id}_{$period}",
        'initiated_at'    => now()->subMinutes(5),
    ]);

    PayoutItem::create([
        'payout_id'   => $payout->id,
        'earning_id'  => $earning->id,
        'amount_cents'=> $earning->outstanding_cents,
    ]);

    // Provider reports 'paid' on checkStatus
    $providerMock = Mockery::mock(MockPaymentProvider::class)->makePartial();
    $providerMock->__construct('success');
    $providerMock->shouldNotReceive('pay');
    $providerMock->shouldReceive('checkStatus')
        ->once()
        ->andReturn(new \App\Services\PaymentProvider\PaymentStatusResponse('paid'));
    app()->instance(PaymentProviderInterface::class, $providerMock);

    ProcessInstructorPayoutJob::dispatchSync($payout->id);

    expect($payout->fresh()->status->value)->toBe('paid');
    expect($earning->fresh()->paid_cents)->toBe(5000);
});

it('marks payout as failed on permanent provider failure', function () {
    $period = now()->subMonth()->format('Y-m');
    $earning = setupEarning($period);

    app()->bind(PaymentProviderInterface::class, fn () => new MockPaymentProvider('failure'));

    $payout = Payout::factory()->create([
        'instructor_id'   => $earning->instructor_id,
        'period'          => $period,
        'amount_cents'    => $earning->outstanding_cents,
        'status'          => 'pending',
        'idempotency_key' => "payout_{$earning->instructor_id}_{$period}",
    ]);

    PayoutItem::create([
        'payout_id'   => $payout->id,
        'earning_id'  => $earning->id,
        'amount_cents'=> $earning->outstanding_cents,
    ]);

    ProcessInstructorPayoutJob::dispatchSync($payout->id);

    expect($payout->fresh()->status->value)->toBe('failed');
    expect($earning->fresh()->paid_cents)->toBe(0);
});
