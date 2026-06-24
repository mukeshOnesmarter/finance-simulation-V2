<?php

namespace App\Enums;

enum BalancedScorecardCategory: string
{
    case FINANCIAL = 'financial';
    case OPERATIONAL = 'operational';
    case CUSTOMER = 'customer';
    case EXTERNAL = 'external';
    case SYNTHESIS = 'synthesis';
}
