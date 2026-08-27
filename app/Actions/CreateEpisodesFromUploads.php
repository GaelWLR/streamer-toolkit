<?php

namespace App\Actions;

use App\Models\Episode;
use App\Models\Series;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

class CreateEpisodesFromUploads
{
    /**
     * @param  array<int, UploadedFile>  $files
     * @return Collection<int, Episode>
     */
    public function handle(Series $series, array $files): Collection
    {
        $next = ((int) $series->episodes()->max('number')) + 1;

        return collect($files)
            ->sortBy(fn (UploadedFile $file) => $file->getClientOriginalName())
            ->values()
            ->map(function (UploadedFile $file) use ($series, &$next) {
                $episode = new Episode([
                    'number' => (string) $next++,
                    'background_path' => $file->store("series/{$series->id}", 'backgrounds'),
                ]);
                $episode->series()->associate($series);
                $episode->save();

                return $episode;
            });
    }
}
