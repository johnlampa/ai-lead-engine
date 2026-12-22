<?php

namespace App\Services\Replies;

use App\Contracts\ReplySender;
use App\Models\ReplyDraft;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

class MailReplySender implements ReplySender
{
    public function send(ReplyDraft $draft): void
    {
        Mail::raw($draft->body, fn (Message $mail) => $mail
            ->to($draft->lead->email, $draft->lead->name)
            ->subject($draft->subject));
    }
}
