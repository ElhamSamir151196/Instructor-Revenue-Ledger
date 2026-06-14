<?php
namespace App\Enums;

enum PayoutStatus: string
{
    case Pending    = 'pending';
    case Processing = 'processing';
    case Paid       = 'paid';
    case Failed     = 'failed';
    case Unknown    = 'unknown';

    public function isPaid(): bool
    {
        return $this === self::Paid;
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Paid, self::Failed, self::Unknown]);
    }
}