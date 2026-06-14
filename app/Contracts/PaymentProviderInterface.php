<?php

namespace App\Contracts;

use App\Services\PaymentProvider\PaymentResponse;
use App\Services\PaymentProvider\PaymentStatusResponse;

interface PaymentProviderInterface
{
    /**
     * Initiate a payment to a recipient.
     *
     * Implementations MUST be idempotent on $idempotencyKey.
     *
     * @throws \App\Exceptions\PaymentFailedException   On a permanent, non-retryable failure.
     * @throws \App\Exceptions\PaymentTimeoutException  When the outcome is unknown (timeout / network).
     */
    public function pay(
        string $idempotencyKey,
        int    $amountCents,
        string $recipientAccount,
    ): PaymentResponse;

    /**
     * Query the provider for the current status of a previously initiated payment.
     *
     * Returns a response whose status is one of: 'paid' | 'failed' | 'pending'
     */
    public function checkStatus(string $idempotencyKey): PaymentStatusResponse;
}
