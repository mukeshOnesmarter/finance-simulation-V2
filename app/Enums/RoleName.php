<?php

namespace App\Enums;

enum RoleName: string
{
    case SUPER_ADMIN = 'super_admin';
    case ADMIN = 'admin';
    case FACULTY = 'faculty';
    case STUDENT = 'student';
}
