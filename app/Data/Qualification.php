<?php

namespace App\Data;

use App\Enums\Intent;
use App\Enums\Timeframe;
use App\Exceptions\InvalidQualification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class Qualification
{
    public function __construct(
        public Intent $intent,
        public float $confidence,
        public string $summary,
        public ?int $budget = null,
        public ?int $bedrooms = null,
        public ?string $city = null,
        public Timeframe $timeframe = Timeframe::Unknown,
        public bool $urgent = false,
        public string $source = 'rules',
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $source): self
    {
        $validator = Validator::make($data, [
            'intent' => ['required', Rule::enum(Intent::class)],
            'confidence' => ['required', 'numeric', 'between:0,1'],
            'summary' => ['required', 'string', 'max:500'],
            'budget' => ['nullable', 'integer', 'between:1,20000'],
            'bedrooms' => ['nullable', 'integer', 'between:0,20'],
            'city' => ['nullable', 'string', 'max:100'],
            'timeframe' => ['required', Rule::enum(Timeframe::class)],
            'urgent' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            throw new InvalidQualification($validator->errors()->first());
        }

        $valid = $validator->validated();

        return new self(
            intent: Intent::from($valid['intent']),
            confidence: (float) $valid['confidence'],
            summary: $valid['summary'],
            budget: isset($valid['budget']) ? (int) $valid['budget'] : null,
            bedrooms: isset($valid['bedrooms']) ? (int) $valid['bedrooms'] : null,
            city: ($valid['city'] ?? null) ?: null,
            timeframe: Timeframe::from($valid['timeframe']),
            urgent: (bool) $valid['urgent'],
            source: $source,
        );
    }

    /** @param array<string, mixed> $changes */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
