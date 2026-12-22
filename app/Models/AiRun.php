<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $task
 * @property string $provider
 * @property ?string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property float $cost
 * @property int $latency_ms
 * @property ?string $error
 * @property Carbon $created_at
 */
class AiRun extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['cost' => 'float'];
    }
}
