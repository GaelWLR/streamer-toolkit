<?php

namespace App\Actions;

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Series;

class RegenerateSeries
{
    public function handle(Series $series, bool $force = false): int
    {
        $episodes = $force ? $series->loadMissing('episodes.renders')->episodes : $series->staleEpisodes();

        return $episodes
            ->each(fn (Episode $episode) => RenderThumbnail::dispatch($episode))
            ->count();
    }
}
