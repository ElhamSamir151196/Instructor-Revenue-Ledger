<?php

namespace App\Services\PaymentProvider;

/**
 * Returned by PaymentProviderInterface::checkStatus().
 *
 * Possible statuses: 'paid' | 'failed' | 'pending'
 */
readonly class PaymentStatusResponse
{
    public function __construct(
        public string $status,
    ) {}

    public function isPaid(): bool    { return $this->status === 'paid'; }
    public function isFailed(): bool  { return $this->status === 'failed'; }
    public function isPending(): bool { return $this->status === 'pending'; }
}
