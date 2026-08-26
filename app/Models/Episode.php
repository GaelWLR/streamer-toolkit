<?php

namespace App\Models;

use Database\Factories\EpisodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @use HasFactory<EpisodeFactory>
 */
class Episode extends Model
{
    /** @use HasFactory<EpisodeFactory> */
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn (Episode $episode) => $episode->version = $episode->getOriginal('version') + 1);
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    protected function casts(): array
    {
        return [
            'focal_x' => 'integer',
            'focal_y' => 'integer',
            'zoom' => 'float',
        ];
    }
}
