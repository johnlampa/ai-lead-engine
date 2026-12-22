<?php

namespace App\Enums;

enum CrmStatus: string
{
    case NotRequired = 'not_required';
    case Pending = 'pending';
    case Synced = 'synced';
    case Failed = 'failed';
}
