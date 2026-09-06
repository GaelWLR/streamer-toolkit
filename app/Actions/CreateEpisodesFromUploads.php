<?php

namespace App\Actions;

use App\Models\Episode;
use App\Models\Series;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreateEpisodesFromUploads
{
    private const MAX_ATTEMPTS = 3;

    /**
     * An episode with no image yet. It shares handle()'s numbering and its
     * retry loop, because two people adding an episode at once collide the same
     * way a double upload does. Once the retries are exhausted the constraint
     * violation still escapes: EpisodeUploadController turns that into a
     * validation error, while EpisodeController::store lets it surface.
     */
    public function createBlank(Series $series): Episode
    {
        $episode = $this->createEpisodes($series, collect([null]))->first();

        assert($episode instanceof Episode);

        return $episode;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @return Collection<int, Episode>
     */
    public function handle(Series $series, array $files): Collection
    {
        $paths = collect($files)
            ->sortBy(fn (UploadedFile $file) => $file->getClientOriginalName())
            ->values()
            ->map(function (UploadedFile $file) use ($series) {
                $path = $file->store($series->storageDirectory(), 'backgrounds');

                if ($path === false) {
                    throw new RuntimeException("Failed to store the uploaded background [{$file->getClientOriginalName()}].");
                }

                return $path;
            });

        return $this->createEpisodes($series, $paths);
    }

    /**
     * Numbering reads the current max then inserts, so two uploads racing on the
     * same series can compute the same next number. The unique index on
     * (series_id, number) rejects the collision instead of silently duplicating
     * it; retrying re-reads a fresh max and resolves it without surfacing the
     * constraint violation to the caller.
     *
     * @param  Collection<int, string>|Collection<int, null>  $paths
     * @return Collection<int, Episode>
     */
    private function createEpisodes(Series $series, Collection $paths, int $attempt = 1): Collection
    {
        try {
            return DB::transaction(function () use ($series, $paths) {
                $next = ((int) $series->episodes()->lockForUpdate()->max(DB::raw('CAST(number AS INTEGER)'))) + 1;

                return $paths->map(function (?string $path) use ($series, &$next) {
                    $episode = new Episode([
                        'number' => (string) $next++,
                        'background_path' => $path,
                    ]);
                    $episode->series()->associate($series);
                    $episode->save();

                    return $episode;
                });
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($attempt >= self::MAX_ATTEMPTS) {
                throw $exception;
            }

            return $this->createEpisodes($series, $paths, $attempt + 1);
        }
    }
}
