<?php

namespace App\Enums;

enum Timeframe: string
{
    case Immediate = 'immediate';
    case Within30Days = 'within_30_days';
    case Within90Days = 'within_90_days';
    case Later = 'later';
    case Unknown = 'unknown';
}
