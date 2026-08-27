<?php

namespace App\Actions;

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use Illuminate\Database\UniqueConstraintViolationException;

class RegenerateSeries
{
    public function handle(Series $series, bool $force = false): int
    {
        $episodes = $force ? $series->episodesWithContext() : $series->staleEpisodes();

        return $episodes
            ->each(function (Episode $episode) {
                $this->markPending($episode);
                RenderThumbnail::dispatch($episode);
            })
            ->count();
    }

    /**
     * Persists a pending render row synchronously so the status endpoint reports
     * work in flight the instant this request responds, instead of reporting
     * missing/stale until a worker picks the job off the queue. It also gives
     * a later regeneration request, or a concurrent one, a row to recognise as
     * already handled and skip.
     *
     * An episode whose current render is already downloadable is left alone:
     * under `force` the job re-renders it anyway, and flipping the row to
     * pending in the meantime would strip a perfectly good PNG of its download
     * link and drop it out of the zip for the duration of the re-render.
     *
     * updated_at is written explicitly because re-queueing a row that already
     * says pending changes no other attribute, so Eloquent would skip the write
     * and leave the timeout clock frozen at the moment the lost job started.
     *
     * Two genuinely concurrent requests can both pass staleEpisodes() before
     * either writes here, and then collide on the unique (episode_id,
     * source_hash) index. That collision means the other request already
     * reached the exact state this one was trying to reach, so it is treated
     * as success rather than left to surface as a 500.
     */
    private function markPending(Episode $episode): void
    {
        if ($episode->currentRender()?->isDownloadable()) {
            return;
        }

        try {
            Render::unguarded(fn () => Render::updateOrCreate(
                ['episode_id' => $episode->id, 'source_hash' => $episode->sourceHash()],
                ['layout_slug' => $episode->series->layout_slug, 'status' => 'pending', 'error' => null, 'updated_at' => now()],
            ));
        } catch (UniqueConstraintViolationException) {
            // A concurrent request already marked this episode pending at this hash.
        }
    }
}
