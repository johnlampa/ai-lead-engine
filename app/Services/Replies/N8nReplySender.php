<?php

namespace App\Services\Replies;

use App\Contracts\ReplySender;
use App\Exceptions\DeliveryUnconfirmed;
use App\Models\ReplyDraft;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class N8nReplySender implements ReplySender
{
    /** @param array{url: ?string, token: ?string} $config */
    public function __construct(private array $config) {}

    public function send(ReplyDraft $draft): void
    {
        try {
            Http::withHeaders(['X-Webhook-Token' => (string) $this->config['token']])
                ->connectTimeout(5)
                ->timeout(30)
                ->post((string) $this->config['url'], [
                    'draft_id' => $draft->id,
                    'to' => $draft->lead->email,
                    'subject' => $draft->subject,
                    'body' => $draft->body,
                ])
                ->throw();
        } catch (ConnectionException $e) {
            // Refused connections are safe to retry. A timeout is not: n8n may have sent the email already.
            if (preg_match('/timed? ?out/i', $e->getMessage())) {
                throw new DeliveryUnconfirmed('n8n did not confirm delivery in time.', previous: $e);
            }

            throw $e;
        }
    }
}
