<?php

namespace App\Actions;

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Rendering\SourceHash;

class RegenerateSeries
{
    public function handle(Series $series, bool $force = false): int
    {
        $series->loadMissing('episodes.renders');
        $series->episodes->each(fn (Episode $episode) => $episode->setRelation('series', $series));

        $episodes = $force ? $series->episodes : $series->staleEpisodes();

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
     */
    private function markPending(Episode $episode): void
    {
        $hash = SourceHash::for($episode);

        Render::unguarded(fn () => Render::updateOrCreate(
            ['episode_id' => $episode->id, 'source_hash' => $hash],
            ['layout_slug' => $episode->series->layout_slug, 'status' => 'pending', 'error' => null],
        ));
    }
}
