<?php

namespace App\Models;

use Database\Factories\RenderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $episode_id
 * @property string $layout_slug
 * @property string $source_hash
 * @property string|null $output_path
 * @property string $status
 * @property string|null $error
 * @property Carbon|null $updated_at
 * @property-read Episode $episode
 *
 * @use HasFactory<RenderFactory>
 */
class Render extends Model
{
    /** @use HasFactory<RenderFactory> */
    use HasFactory;

    /**
     * The worker runs with --tries=1 --timeout=180, so a job that is ever going
     * to finish has finished well inside this window. A row still pending past
     * it was orphaned — a dead worker, a killed process, a job whose model no
     * longer exists — and must become re-queueable instead of blocking its
     * episode behind a spinner that never resolves.
     */
    public const PENDING_TIMEOUT_MINUTES = 10;

    protected $guarded = ['source_hash', 'status', 'output_path'];

    /** @return BelongsTo<Episode, $this> */
    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }

    public function hasStalled(): bool
    {
        return $this->status === 'pending'
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes(self::PENDING_TIMEOUT_MINUTES));
    }

    /**
     * The single answer to "can this render be handed to the user?", shared by
     * the status endpoint, the per-render download, the zip and the staleness
     * check, so a render whose file has vanished can never read as available in
     * one place and be excluded in another.
     */
    public function isDownloadable(): bool
    {
        return $this->status === 'done'
            && $this->output_path !== null
            && Storage::disk('renders')->exists($this->output_path);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending' && ! $this->hasStalled();
    }
}
