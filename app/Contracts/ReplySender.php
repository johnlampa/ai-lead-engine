<?php

namespace App\Contracts;

use App\Models\ReplyDraft;

interface ReplySender
{
    public function send(ReplyDraft $draft): void;
}
