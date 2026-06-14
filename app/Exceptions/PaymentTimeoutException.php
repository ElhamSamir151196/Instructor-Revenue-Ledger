<?php

namespace App\Exceptions;

use RuntimeException;

class PaymentTimeoutException extends RuntimeException
{
    public function __construct(string $reason = 'Payment request timed out; outcome is unknown.')
    {
        parent::__construct($reason);
    }
}
