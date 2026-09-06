<?php

namespace App\Models;

use App\Rendering\SourceHash;
use App\Support\BackgroundPreview;
use Database\Factories\EpisodeFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $series_id
 * @property string $number
 * @property string|null $background_path
 * @property int $focal_x
 * @property int $focal_y
 * @property float $zoom
 * @property string|null $video_title
 * @property string|null $video_description
 * @property string|null $youtube_video_id
 * @property int $version
 * @property-read Series $series
 * @property-read Collection<int, Render> $renders
 *
 * @use HasFactory<EpisodeFactory>
 */
class Episode extends Model
{
    /**
     * Attributes that change the rendered image. The YouTube metadata columns
     * are deliberately absent: editing a description must not invalidate a PNG.
     *
     * @var array<int, string>
     */
    public const RENDER_ATTRIBUTES = ['number', 'background_path', 'focal_x', 'focal_y', 'zoom'];

    /** @use HasFactory<EpisodeFactory> */
    use HasFactory;

    protected $guarded = ['version'];

    private ?string $sourceHash = null;

    /**
     * The render matching this episode's current source hash, if any.
     * A stale or missing render, or one at a different hash, returns null.
     */
    public function currentRender(): ?Render
    {
        return $this->renders->first(fn (Render $render) => $render->source_hash === $this->sourceHash());
    }

    /**
     * Whether this episode needs no further work: its current render is either
     * downloadable or genuinely in flight. A render pending past the timeout is
     * neither, so the episode becomes stale again and can be re-queued.
     */
    public function hasUsableRender(): bool
    {
        $render = $this->currentRender();

        return $render !== null && ($render->isDownloadable() || $render->isPending());
    }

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

    /**
     * The current SourceHash for this episode, computed once and cached on the
     * instance: staleEpisodes() and RegenerateSeries both need it for the same
     * episode within a single request, and it is a handful of file hashes.
     * Assumes the episode is not mutated between calls on the same instance.
     */
    public function sourceHash(): string
    {
        return $this->sourceHash ??= SourceHash::for($this);
    }

    protected static function booted(): void
    {
        static::deleting(fn (Episode $episode) => $episode->deleteFiles());

        static::updating(function (Episode $episode) {
            if ($episode->isDirty(self::RENDER_ATTRIBUTES)) {
                $episode->version = (int) $episode->getOriginal('version') + 1;
            }
        });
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

    /**
     * The rows cascade in the database; the files do not. Without this the
     * background, its preview and every render PNG survive the episode forever.
     */
    private function deleteFiles(): void
    {
        if ($this->background_path !== null) {
            Storage::disk('backgrounds')->delete([$this->background_path, BackgroundPreview::pathFor($this)]);
        }

        $outputs = $this->renders()->whereNotNull('output_path')->pluck('output_path')->all();

        if ($outputs !== []) {
            Storage::disk('renders')->delete($outputs);
        }
    }
}
