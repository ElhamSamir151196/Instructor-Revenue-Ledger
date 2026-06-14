<?php

namespace App\Exceptions;

use RuntimeException;

class SubscriptionNotActiveException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Cannot refund a cancelled subscription.');
    }
}
