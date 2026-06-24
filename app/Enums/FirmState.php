<?php

namespace App\Enums;

enum FirmState: string
{
    case ACTIVE = 'ACTIVE';
    case AUTOMATED = 'AUTOMATED';
    case DISBANDED = 'DISBANDED';
}
