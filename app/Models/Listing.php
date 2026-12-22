<?php

namespace App\Models;

use Database\Factories\ListingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $reference
 * @property string $title
 * @property string $city
 * @property int $bedrooms
 * @property int $rent
 * @property Carbon $available_from
 * @property bool $is_available
 */
class Listing extends Model
{
    /** @use HasFactory<ListingFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'available_from' => 'date',
            'is_available' => 'boolean',
        ];
    }
}
