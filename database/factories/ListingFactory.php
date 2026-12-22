<?php

namespace Database\Factories;

use App\Models\Listing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Listing> */
class ListingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => 'NG-'.fake()->unique()->numberBetween(1000, 9999),
            'title' => fake()->streetName().' apartment',
            'city' => 'Austin',
            'bedrooms' => 2,
            'rent' => 1800,
            'available_from' => now()->addWeek(),
            'is_available' => true,
        ];
    }
}
