<?php

namespace Database\Factories;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Lead> */
class LeadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'idempotency_key' => Str::uuid()->toString(),
            'source' => 'website',
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'message' => 'Looking for a 2 bedroom apartment in Austin next month, budget $1,800.',
        ];
    }
}
