<?php

namespace App\Services\Replies;

use App\Data\ReplyContent;
use App\Exceptions\UnsafeReply;
use App\Models\Lead;
use App\Models\Listing;
use Illuminate\Support\Collection;

class ReplyGuard
{
    /** @param Collection<int, Listing> $listings */
    public function check(ReplyContent $reply, Lead $lead, Collection $listings): void
    {
        $length = mb_strlen($reply->body);

        if ($length < 40 || $length > 3000 || mb_strlen($reply->subject) > 200 || trim($reply->subject) === '') {
            throw new UnsafeReply('Reply length is outside the allowed range.');
        }

        if (preg_match('/\[[^\]]+\]|\{\{|https?:\/\//i', $reply->body)) {
            throw new UnsafeReply('Reply contains a placeholder or a link.');
        }

        $allowed = $listings->pluck('rent')->push($lead->budget)->filter()->all();
        preg_match_all('/\$\s?(\d[\d,]*)/', $reply->body, $amounts);

        foreach ($amounts[1] as $amount) {
            if (! in_array((int) str_replace(',', '', $amount), $allowed, true)) {
                throw new UnsafeReply("Reply quotes \${$amount}, which is not the rent of a matched listing.");
            }
        }

        preg_match_all('/\bNG-\d+\b/', $reply->body, $references);

        if ($unknown = array_diff($references[0], $listings->pluck('reference')->all())) {
            throw new UnsafeReply('Reply mentions unknown listing '.reset($unknown).'.');
        }
    }
}
