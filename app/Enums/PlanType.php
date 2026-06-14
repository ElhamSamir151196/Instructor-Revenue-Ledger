<?php
namespace App\Enums;

enum PlanType: string
{
    case Monthly   = 'monthly';
    case Quarterly = 'quarterly';
    case Annual    = 'annual';
}