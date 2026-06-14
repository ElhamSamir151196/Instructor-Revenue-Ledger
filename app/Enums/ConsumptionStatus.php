<?php
namespace App\Enums;

enum ConsumptionStatus: string
{
    case Active   = 'active';
    case Reversed = 'reversed';
}