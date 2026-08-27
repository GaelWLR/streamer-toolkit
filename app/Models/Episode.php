<?php

namespace App\Models;

use Database\Factories\EpisodeFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $series_id
 * @property string $number
 * @property string|null $background_path
 * @property int $focal_x
 * @property int $focal_y
 * @property float $zoom
 * @property int $version
 * @property-read Series $series
 * @property-read Collection<int, Render> $renders
 *
 * @use HasFactory<EpisodeFactory>
 */
class Episode extends Model
{
    /** @use HasFactory<EpisodeFactory> */
    use HasFactory;

    protected $guarded = ['version'];

    /** @return HasMany<Render, $this> */
    public function renders(): HasMany
    {
        return $this->hasMany(Render::class);
    }

    /** @return BelongsTo<Series, $this> */
    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    protected static function booted(): void
    {
        static::updating(fn (Episode $episode) => $episode->version = (int) $episode->getOriginal('version') + 1);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'focal_x' => 'integer',
            'focal_y' => 'integer',
            'zoom' => 'float',
        ];
    }
}
