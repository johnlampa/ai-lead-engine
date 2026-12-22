<?php

namespace App\Data;

final readonly class CrmResult
{
    public function __construct(
        public string $contactId,
        public string $dealId,
    ) {}
}
