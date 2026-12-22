<?php

namespace App\Enums;

enum Priority: string
{
    case Urgent = 'urgent';
    case Hot = 'hot';
    case Warm = 'warm';
    case Cold = 'cold';
}
