<?php

namespace App\Enums;

enum CertificationState: string
{
    case NOT_STARTED = 'NOT_STARTED';
    case OFFICER_1_SIGNED = 'OFFICER_1_SIGNED';
    case OFFICER_2_SIGNED = 'OFFICER_2_SIGNED';
    case CERTIFIED = 'CERTIFIED';
    case OVERRIDDEN = 'OVERRIDDEN';
}
