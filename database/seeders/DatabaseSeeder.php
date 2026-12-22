<?php

namespace Database\Seeders;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $listings = [
            ['NG-1001', 'Maple Court studio', 'Austin', 0, 1150],
            ['NG-1002', 'Eastside Lofts 1B', 'Austin', 1, 1475],
            ['NG-1003', 'Barton Ridge 2B', 'Austin', 2, 1795],
            ['NG-1004', 'Mueller Row townhome', 'Austin', 3, 2650],
            ['NG-1005', 'Old Settlers 2B', 'Round Rock', 2, 1590],
            ['NG-1006', 'Brushy Creek house', 'Round Rock', 4, 2895],
            ['NG-1007', 'Falcon Pointe 3B', 'Pflugerville', 3, 2150],
            ['NG-1008', 'Lakeline 1B', 'Cedar Park', 1, 1395],
            ['NG-1009', 'Whitestone house', 'Cedar Park', 3, 2350],
            ['NG-1010', 'Blue Hole cottage', 'Georgetown', 2, 1680],
        ];

        foreach ($listings as $i => [$reference, $title, $city, $bedrooms, $rent]) {
            Listing::updateOrCreate(['reference' => $reference], [
                'title' => $title,
                'city' => $city,
                'bedrooms' => $bedrooms,
                'rent' => $rent,
                'available_from' => now()->addDays(7 * ($i % 4)),
            ]);
        }

        if (! app()->isProduction()) {
            User::updateOrCreate(
                ['email' => 'demo@northgate.test'],
                ['name' => 'Dana Reyes', 'password' => 'password'],
            );
        }
    }
}
