<?php

namespace App\Models;

use App\Rendering\SourceHash;
use Database\Factories\RenderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $episode_id
 * @property string $layout_slug
 * @property string $source_hash
 * @property string|null $output_path
 * @property string $status
 * @property string|null $error
 * @property-read Episode $episode
 *
 * @use HasFactory<RenderFactory>
 */
class Render extends Model
{
    /** @use HasFactory<RenderFactory> */
    use HasFactory;

    protected $guarded = ['source_hash', 'status', 'output_path'];

    /** @return BelongsTo<Episode, $this> */
    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }

    public function isStale(): bool
    {
        return $this->source_hash !== SourceHash::for($this->episode);
    }
}
