<?php

namespace App\Models;

use Database\Factories\SeriesFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $title
 * @property string $layout_slug
 * @property array<string, string>|null $color_roles
 * @property array<string, string>|null $font_roles
 * @property string|null $video_title_template
 * @property string|null $video_description_template
 * @property int $version
 * @property-read User $user
 * @property-read Collection<int, Episode> $episodes
 *
 * @use HasFactory<SeriesFactory>
 */
class Series extends Model
{
    /**
     * Attributes that change the rendered image. Everything else — the admin
     * name, the YouTube metadata templates — leaves existing renders valid, so
     * writing to it must not bump the version that feeds the source hash.
     *
     * @var array<int, string>
     */
    public const RENDER_ATTRIBUTES = ['title', 'layout_slug', 'color_roles', 'font_roles'];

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
     * Episodes ready to answer currentRender(): their renders are eager loaded
     * and their series relation points back at this instance. Every caller that
     * reads a render status needs both, and a caller that forgets pays N lazy
     * loads plus three file hashes per episode.
     *
     * @return Collection<int, Episode>
     */
    public function episodesWithContext(): Collection
    {
        $this->loadMissing('episodes.renders');

        return $this->episodes->each(fn (Episode $episode) => $episode->setRelation('series', $this));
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
     * Episodes with no downloadable and no in-flight render at their current
     * source hash. A render already pending counts as handled so a second
     * regeneration request does not re-queue work in flight — unless it has
     * been pending past the timeout, in which case nothing is in flight and the
     * episode must become re-queueable again.
     *
     * @return Collection<int, Episode>
     */
    public function staleEpisodes(): Collection
    {
        return $this->episodesWithContext()
            ->filter(fn (Episode $episode) => ! $episode->hasUsableRender())
            ->values();
    }

    public function storageDirectory(): string
    {
        return "series/{$this->id}";
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::deleting(fn (Series $series) => $series->deleteFiles());

        static::updating(function (Series $series) {
            if ($series->isDirty(self::RENDER_ATTRIBUTES)) {
                $series->version = (int) $series->getOriginal('version') + 1;
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'color_roles' => 'array',
            'font_roles' => 'array',
        ];
    }

    /**
     * Episodes cascade in the database, so their own deleting hook never fires
     * here. The whole series directory goes on both disks instead, which also
     * takes the background previews stored alongside their originals.
     */
    private function deleteFiles(): void
    {
        Storage::disk('backgrounds')->deleteDirectory($this->storageDirectory());
        Storage::disk('renders')->deleteDirectory($this->storageDirectory());
    }
}
