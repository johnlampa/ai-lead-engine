<?php

namespace App\Data;

final readonly class ReplyContent
{
    public function __construct(
        public string $subject,
        public string $body,
        public string $source,
    ) {}
}
