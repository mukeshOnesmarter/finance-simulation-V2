<?php

namespace App\Enums;

enum FirmTeamRole: string
{
    case MEMBER = 'MEMBER';
    case CEO_DESIGNATED = 'CEO_DESIGNATED';
    case CFO_DESIGNATED = 'CFO_DESIGNATED';
    case OFFICER = 'OFFICER';
}
