<?php

namespace App\Enums;

enum RevisionTaskStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Postponed = 'postponed';
}
