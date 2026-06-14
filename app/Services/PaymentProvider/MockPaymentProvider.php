<?php

namespace App\Services\PaymentProvider;

use App\Contracts\PaymentProviderInterface;
use App\Exceptions\PaymentFailedException;
use App\Exceptions\PaymentTimeoutException;

/**
 * Mock payment provider for development / testing.
 *
 * Weighted random outcomes (configurable via $forceOutcome):
 *   60% → SUCCESS
 *   25% → FAILURE  (PaymentFailedException — permanent, do NOT retry)
 *   15% → TIMEOUT  (PaymentTimeoutException — outcome secretly succeeded, check via checkStatus)
 */
class MockPaymentProvider implements PaymentProviderInterface
{
    /**
     * Keys that timed out but actually went through on the provider side.
     * Static so it survives across calls within the same PHP process (simulates provider memory).
     *
     * @var array<string, bool>
     */
    private static array $secretlySucceeded = [];

    /**
     * @param string|null $forceOutcome  Force a specific outcome: 'success' | 'failure' | 'timeout'
     *                                   Null = use weighted random.
     */
    public function __construct(
        private readonly ?string $forceOutcome = null,
    ) {}

    // -------------------------------------------------------------------------
    // PaymentProviderInterface
    // -------------------------------------------------------------------------

    public function pay(
        string $idempotencyKey,
        int    $amountCents,
        string $recipientAccount,
    ): PaymentResponse {
        $outcome = $this->resolveOutcome();

        return match ($outcome) {
            'success' => $this->handleSuccess($idempotencyKey),
            'failure' => $this->handleFailure(),
            'timeout' => $this->handleTimeout($idempotencyKey),
        };
    }

    public function checkStatus(string $idempotencyKey): PaymentStatusResponse
    {
        if (isset(self::$secretlySucceeded[$idempotencyKey])) {
            return new PaymentStatusResponse('paid');
        }

        return new PaymentStatusResponse('pending');
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** Resolve which outcome to simulate. */
    private function resolveOutcome(): string
    {
        if ($this->forceOutcome !== null) {
            return $this->forceOutcome;
        }

        // Weighted random: 60 / 25 / 15
        $roll = random_int(1, 100);

        return match (true) {
            $roll <= 60 => 'success',
            $roll <= 85 => 'failure',   // 61–85
            default     => 'timeout',  // 86–100
        };
    }

    /** 60% path — payment went through. */
    private function handleSuccess(string $idempotencyKey): PaymentResponse
    {
        return new PaymentResponse(
            success: true,
            ref: 'mock_ref_' . uniqid(),
        );
    }

    /** 25% path — permanent failure. */
    private function handleFailure(): never
    {
        throw new PaymentFailedException('Permanent failure');
    }

    /**
     * 15% path — timeout.
     * Secretly record the key as succeeded so checkStatus() returns 'paid'.
     */
    private function handleTimeout(string $idempotencyKey): never
    {
        self::$secretlySucceeded[$idempotencyKey] = true;

        throw new PaymentTimeoutException(
            "Payment request timed out for key [{$idempotencyKey}]. Outcome unknown."
        );
    }

    // -------------------------------------------------------------------------
    // Testing utility
    // -------------------------------------------------------------------------

    /** Reset static state between tests. */
    public static function resetState(): void
    {
        self::$secretlySucceeded = [];
    }
}
