<?php

namespace App\Data;

use App\Enums\Priority;

final readonly class Score
{
    /** @param array<string, int> $reasons points awarded per rule */
    public function __construct(
        public int $points,
        public Priority $priority,
        public array $reasons,
    ) {}
}
