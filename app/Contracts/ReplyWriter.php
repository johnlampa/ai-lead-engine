<?php

namespace App\Contracts;

use App\Data\ReplyContent;
use App\Models\Lead;
use App\Models\Listing;
use Illuminate\Support\Collection;

interface ReplyWriter
{
    /** @param Collection<int, Listing> $listings */
    public function write(Lead $lead, Collection $listings): ReplyContent;
}
