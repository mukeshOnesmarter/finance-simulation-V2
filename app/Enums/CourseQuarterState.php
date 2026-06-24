<?php

namespace App\Enums;

enum CourseQuarterState: string
{
    // LOCKED, OPEN, and CLOSED are the operative values for the Phase 4 decision workflow.
    case LOCKED = 'LOCKED';
    case PENDING = 'PENDING';
    case OPEN = 'OPEN';
    case CLOSED = 'CLOSED';
    case CLOSED_DECISIONS = 'CLOSED_DECISIONS';
    case CLOSED_PROCESSING = 'CLOSED_PROCESSING';
    case CLOSED_RELEASED = 'CLOSED_RELEASED';
}
