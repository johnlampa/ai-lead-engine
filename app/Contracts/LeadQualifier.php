<?php

namespace App\Contracts;

use App\Data\Qualification;
use App\Models\Lead;

interface LeadQualifier
{
    public function qualify(Lead $lead): Qualification;
}
