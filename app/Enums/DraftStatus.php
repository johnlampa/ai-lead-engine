<?php

namespace App\Enums;

enum DraftStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Sent = 'sent';
    case Unconfirmed = 'unconfirmed';
    case Failed = 'failed';
}
