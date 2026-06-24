<?php

namespace App\Enums;

enum EnrollmentState: string
{
    case INVITED = 'INVITED';
    case ENROLLED = 'ENROLLED';
    case ASSIGNED = 'ASSIGNED';
    case ACTIVE = 'ACTIVE';
}
