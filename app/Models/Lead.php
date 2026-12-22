<?php

namespace App\Models;

use App\Data\Qualification;
use App\Enums\CrmStatus;
use App\Enums\Intent;
use App\Enums\LeadStatus;
use App\Enums\Priority;
use App\Enums\Timeframe;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $idempotency_key
 * @property string $source
 * @property string $name
 * @property string $email
 * @property ?string $phone
 * @property string $message
 * @property LeadStatus $status
 * @property ?string $duplicate_of_id
 * @property ?Intent $intent
 * @property ?float $confidence
 * @property ?string $summary
 * @property ?int $budget
 * @property ?int $bedrooms
 * @property ?string $city
 * @property ?Timeframe $timeframe
 * @property bool $urgent
 * @property ?string $qualified_by
 * @property ?int $score
 * @property ?Priority $priority
 * @property ?array<string, int> $score_reasons
 * @property CrmStatus $crm_status
 * @property ?string $crm_contact_id
 * @property ?string $crm_deal_id
 * @property ?Carbon $processed_at
 * @property Carbon $created_at
 */
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory, HasUlids;

    protected $guarded = [];

    protected $attributes = [
        'status' => 'received',
        'crm_status' => 'not_required',
        'urgent' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'intent' => Intent::class,
            'timeframe' => Timeframe::class,
            'priority' => Priority::class,
            'crm_status' => CrmStatus::class,
            'confidence' => 'float',
            'urgent' => 'boolean',
            'score_reasons' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /** @param Builder<Lead> $query */
    #[Scope]
    protected function mostPressingFirst(Builder $query): void
    {
        $query->orderByRaw("case priority when 'urgent' then 0 when 'hot' then 1 when 'warm' then 2 when 'cold' then 3 else 4 end");
    }

    /** @return BelongsToMany<Listing, $this> */
    public function listings(): BelongsToMany
    {
        return $this->belongsToMany(Listing::class)->withPivot('rank')->orderByPivot('rank');
    }

    /** @return HasMany<ReplyDraft, $this> */
    public function drafts(): HasMany
    {
        return $this->hasMany(ReplyDraft::class);
    }

    /** @return HasOne<ReplyDraft, $this> */
    public function latestDraft(): HasOne
    {
        return $this->hasOne(ReplyDraft::class)->latestOfMany();
    }

    /** @return HasMany<LeadEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(LeadEvent::class)->orderBy('id');
    }

    /** @return HasMany<AiRun, $this> */
    public function aiRuns(): HasMany
    {
        return $this->hasMany(AiRun::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    /** @param array<string, mixed> $context */
    public function record(string $type, array $context = []): void
    {
        $this->events()->create(['type' => $type, 'context' => $context ?: null]);
    }

    public function applyQualification(Qualification $qualification): void
    {
        $this->fill([
            'intent' => $qualification->intent,
            'confidence' => $qualification->confidence,
            'summary' => $qualification->summary,
            'budget' => $qualification->budget,
            'bedrooms' => $qualification->bedrooms,
            'city' => $qualification->city,
            'timeframe' => $qualification->timeframe,
            'urgent' => $qualification->urgent,
            'qualified_by' => $qualification->source,
        ]);
    }

    public function firstName(): string
    {
        return explode(' ', trim($this->name))[0];
    }
}
