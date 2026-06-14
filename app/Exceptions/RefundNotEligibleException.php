<?php

namespace App\Exceptions;

use RuntimeException;

class RefundNotEligibleException extends RuntimeException
{
    public function __construct(string $reason = 'Subscription has expired; no refund is available.')
    {
        parent::__construct($reason);
    }
}
