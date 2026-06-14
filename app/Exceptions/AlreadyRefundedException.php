<?php

namespace App\Exceptions;

use RuntimeException;

class AlreadyRefundedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This subscription has already been refunded.');
    }
}
