<?php

namespace App\Models;

use Database\Factories\SeriesFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $title
 * @property string $layout_slug
 * @property array<string, string>|null $color_roles
 * @property array<string, string>|null $font_roles
 * @property int $version
 * @property-read User $user
 * @property-read Collection<int, Episode> $episodes
 *
 * @use HasFactory<SeriesFactory>
 */
class Series extends Model
{
    /** @use HasFactory<SeriesFactory> */
    use HasFactory;

    protected $table = 'series';

    protected $guarded = ['user_id', 'version'];

    /** @return HasMany<Episode, $this> */
    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class);
    }

    /**
     * @param  Builder<Series>  $query
     * @return Builder<Series>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /**
     * Episodes with no successful or in-flight render at their current source hash.
     * A render already pending at the current hash counts as handled, so a
     * second regeneration request does not re-queue work already in flight.
     *
     * @return Collection<int, Episode>
     */
    public function staleEpisodes(): Collection
    {
        $this->loadMissing('episodes.renders');

        return $this->episodes
            ->each(fn (Episode $episode) => $episode->setRelation('series', $this))
            ->filter(fn (Episode $episode) => ! in_array($episode->currentRender()?->status, ['done', 'pending'], true))
            ->values();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::updating(fn (Series $series) => $series->version = (int) $series->getOriginal('version') + 1);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'color_roles' => 'array',
            'font_roles' => 'array',
        ];
    }
}
