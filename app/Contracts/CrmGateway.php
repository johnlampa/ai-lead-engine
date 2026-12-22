<?php

namespace App\Contracts;

use App\Data\CrmResult;
use App\Models\Lead;

interface CrmGateway
{
    /**
     * Must be safe to call more than once for the same lead.
     */
    public function sync(Lead $lead): CrmResult;
}
