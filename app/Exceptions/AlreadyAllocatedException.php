<?php

namespace App\Exceptions;

use RuntimeException;

class AlreadyAllocatedException extends RuntimeException
{
    public function __construct(string $period)
    {
        parent::__construct("Revenue has already been allocated for period: {$period}");
    }
}
