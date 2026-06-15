<?php
namespace App\Jobs;

use App\Contracts\PaymentProviderInterface;
use App\Enums\PayoutStatus;
use App\Exceptions\PaymentFailedException;
use App\Exceptions\PaymentTimeoutException;
use App\Models\Payout;
use App\Services\PaymentProvider\PaymentResponse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessInstructorPayoutJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Maximum number of attempts before the job is marked as failed.
     * We handle our own retry logic carefully to avoid double-pays.
     */
    public int $tries = 3;

    /**
     * Seconds between retry attempts: 10s → 60s → 300s.
     *
     * @var int[]
     */
    public array $backoff = [10, 60, 300];

    /**
     * Maximum seconds the job may run before being killed.
     */
    public int $timeout = 30;

    // -------------------------------------------------------------------------

    public function __construct(
        private readonly int $payoutId,
    ) {
        $this->onQueue('payouts');
    }

    // -------------------------------------------------------------------------

    public function handle(PaymentProviderInterface $provider): void
{
    // ── المرحلة 1: قفل وتحقق من الـ status (جوه transaction) ──────────
    $action = null;

    DB::transaction(function () use (&$action) {
        $payout = Payout::lockForUpdate()->findOrFail($this->payoutId);

        $action = match ($payout->status) {
            PayoutStatus::Paid       => 'skip',
            PayoutStatus::Failed     => 'skip',
            PayoutStatus::Processing => 'recover',
            PayoutStatus::Unknown    => 'recover',
            PayoutStatus::Pending    => 'pay',
        };

        if ($action === 'pay') {
            $payout->update([
                'status'       => PayoutStatus::Processing,
                'initiated_at' => now(),
            ]);
        }
    });

    if ($action === 'skip') {
        return;
    }

    // ── المرحلة 2: Network call برة الـ transaction ────────────────────
    $payout = Payout::findOrFail($this->payoutId);

    if ($action === 'recover') {
        $this->recoverProcessingPayout($payout, $provider);
        return;
    }

    // action === 'pay'
    try {
        $response = $provider->pay(
            $payout->idempotency_key,
            $payout->amount_cents,
            $payout->instructor->payment_account ?? '',
        );
    } catch (PaymentTimeoutException $e) {
        $payout->update([
            'status'   => PayoutStatus::Unknown,
            'metadata' => ['error' => $e->getMessage()],
        ]);
        Log::warning('ProcessInstructorPayoutJob: timeout → unknown.', [
            'payout_id' => $payout->id,
            'error'     => $e->getMessage(),
        ]);
        return;
    } catch (PaymentFailedException $e) {
        $payout->update([
            'status'   => PayoutStatus::Failed,
            'metadata' => ['error' => $e->getMessage()],
        ]);
        Log::error('ProcessInstructorPayoutJob: permanent failure.', [
            'payout_id' => $payout->id,
            'error'     => $e->getMessage(),
        ]);
        return;
    }

    // ── المرحلة 3: سجّل النجاح ─────────────────────────────────────────
    $this->applySuccess($payout, $response);
}
    /*public function handle(PaymentProviderInterface $provider): void
    {
        DB::transaction(function () use ($provider) {
            // ── STEP 1: Load payout with a row-level lock ─────────────────────
            $payout = Payout::lockForUpdate()->findOrFail($this->payoutId);

            // ── STEP 2: Status-based idempotency guard ────────────────────────
            switch ($payout->status) {
                case PayoutStatus::Paid:
                    Log::info('ProcessInstructorPayoutJob: already paid, skipping.', [
                        'payout_id' => $payout->id,
                    ]);
                    return;

                case PayoutStatus::Failed:
                    Log::info('ProcessInstructorPayoutJob: terminal failure, skipping.', [
                        'payout_id' => $payout->id,
                    ]);
                    return;

                case PayoutStatus::Processing:
                    $this->recoverProcessingPayout($payout, $provider);
                    return;

                case PayoutStatus::Unknown:
                    Log::warning('ProcessInstructorPayoutJob: unknown status — manual review needed.', [
                        'payout_id'       => $payout->id,
                        'idempotency_key' => $payout->idempotency_key,
                    ]);
                    $this->recoverProcessingPayout($payout, $provider);
                    return;

                case PayoutStatus::Pending:
                    break;
            }

            // ── STEP 3: Transition to 'processing' ───────────────────────────
            $payout->update([
                'status'       => PayoutStatus::Processing,
                'initiated_at' => now(),
            ]);

            // ── STEP 4: Call the payment provider (outside lock is fine) ─────
            $instructor     = $payout->instructor;
            $idempotencyKey = $payout->idempotency_key;
            $amountCents    = $payout->amount_cents;
            $account        = $instructor->payment_account ?? '';
        });

        // ── STEP 4 cont: Provider call OUTSIDE transaction ────────────────────
        // (لازم يكون برة علشان الـ transaction متفضلش مفتوحة أثناء network call)
        $payout = Payout::findOrFail($this->payoutId);

        if ($payout->status !== PayoutStatus::Processing) {
            return; // اتعالج جوه الـ transaction
        }

        $instructor = $payout->instructor;

        try {
            $response = app(PaymentProviderInterface::class)->pay(
                $payout->idempotency_key,
                $payout->amount_cents,
                $instructor->payment_account ?? '',
            );
        } catch (PaymentTimeoutException $e) {
            $payout->update([
                'status'   => PayoutStatus::Unknown,
                'metadata' => ['error' => $e->getMessage()],
            ]);
            Log::warning('ProcessInstructorPayoutJob: payment timeout → unknown.', [
                'payout_id' => $payout->id,
                'error'     => $e->getMessage(),
            ]);
            return;
        } catch (PaymentFailedException $e) {
            $payout->update([
                'status'   => PayoutStatus::Failed,
                'metadata' => ['error' => $e->getMessage()],
            ]);
            Log::error('ProcessInstructorPayoutJob: permanent payment failure.', [
                'payout_id' => $payout->id,
                'error'     => $e->getMessage(),
            ]);
            return;
        }

        $this->applySuccess($payout, $response);
    }*/

    // -------------------------------------------------------------------------
    // Recovery
    // -------------------------------------------------------------------------

    /**
     * A payout is stuck in 'processing' (crash / deploy mid-job).
     * Ask the provider what actually happened and reconcile.
     */
    private function recoverProcessingPayout(
        Payout $payout,
        PaymentProviderInterface $provider,
    ): void {
        Log::info('ProcessInstructorPayoutJob: recovering processing payout.', [
            'payout_id'       => $payout->id,
            'idempotency_key' => $payout->idempotency_key,
        ]);

        $statusResponse = $provider->checkStatus($payout->idempotency_key);

        if ($statusResponse->isPaid()) {
            // Build a synthetic PaymentResponse using the existing provider_ref
            $syntheticResponse = new PaymentResponse(
                success: true,
                ref: $payout->provider_ref ?? ('recovered_' . $payout->idempotency_key),
            );

            $this->applySuccess($payout, $syntheticResponse);
            return;
        }

        if ($statusResponse->isFailed()) {
            $payout->update(['status' => PayoutStatus::Failed]);

            Log::error('ProcessInstructorPayoutJob: recovery → confirmed failed.', [
                'payout_id' => $payout->id,
            ]);
            return;
        }

        // Still pending on provider side — reset to pending so RunPayoutsCommand
        // can re-dispatch a fresh attempt.
        if ($statusResponse->isPending()) {
            $payout->update(['status' => PayoutStatus::Pending]);

            Log::info('ProcessInstructorPayoutJob: recovery → still pending, reset to pending.', [
                'payout_id' => $payout->id,
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Shared success flow (used by normal path AND recovery)
    // -------------------------------------------------------------------------

    /**
     * Atomically mark payout as paid and update all linked earnings.
     */
    private function applySuccess(Payout $payout, PaymentResponse $response): void
    {
        DB::transaction(function () use ($payout, $response) {
            $payout->update([
                'status'       => PayoutStatus::Paid,
                'provider_ref' => $response->ref,
                'confirmed_at' => now(),
            ]);

            foreach ($payout->payoutItems as $item) {
                $item->earning->increment('paid_cents', $item->amount_cents);
                $item->earning->decrement('outstanding_cents', $item->amount_cents);
            }
        });

        Log::info('ProcessInstructorPayoutJob: payout confirmed paid.', [
            'payout_id'    => $payout->id,
            'provider_ref' => $response->ref,
            'amount_cents' => $payout->amount_cents,
        ]);
    }
}
