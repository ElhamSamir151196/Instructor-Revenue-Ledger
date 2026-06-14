<?php

namespace App\Services\PaymentProvider;

/**
 * Returned by PaymentProviderInterface::pay() on a successful (non-timeout) call.
 */
readonly class PaymentResponse
{
    public function __construct(
        public bool    $success,
        public string  $ref,
        public ?string $error = null,
    ) {}
}
