<?php

namespace App\Exceptions;

use RuntimeException;

class PaymentFailedException extends RuntimeException
{
    public function __construct(string $reason = 'Payment permanently failed.')
    {
        parent::__construct($reason);
    }
}
