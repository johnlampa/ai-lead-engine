<?php

namespace App\Models;

use App\Enums\DraftStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $lead_id
 * @property string $subject
 * @property string $body
 * @property string $source
 * @property DraftStatus $status
 * @property bool $was_edited
 * @property ?int $reviewed_by
 * @property ?Carbon $reviewed_at
 * @property ?Carbon $sent_at
 * @property Lead $lead
 */
class ReplyDraft extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => DraftStatus::class,
            'was_edited' => 'boolean',
            'reviewed_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
