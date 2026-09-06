<?php

namespace App\Http\Controllers;

use App\Actions\CreateEpisodesFromUploads;
use App\Http\Requests\EpisodeRequest;
use App\Models\Episode;
use App\Models\Series;
use App\Support\VideoMetadata;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class EpisodeController extends Controller
{
    public function store(Series $series): RedirectResponse
    {
        $this->authorize('update', $series);

        $episode = app(CreateEpisodesFromUploads::class)->createBlank($series);

        return to_route('episodes.edit', $episode);
    }

    public function edit(Episode $episode): Response
    {
        $this->authorize('update', $episode);

        return Inertia::render('episodes/Form', [
            'episode' => $episode,
            'series' => $episode->series,
            'resolved' => [
                'video_title' => VideoMetadata::title($episode),
                'video_description' => VideoMetadata::description($episode),
            ],
        ]);
    }

    public function update(EpisodeRequest $request, Episode $episode): RedirectResponse
    {
        $this->authorize('update', $episode);

        $attributes = $request->safe()->except('background');

        if ($request->hasFile('background')) {
            $previous = $episode->background_path;
            $attributes['background_path'] = $request->file('background')
                ->store($episode->series->storageDirectory(), 'backgrounds');

            if ($previous !== null) {
                Storage::disk('backgrounds')->delete([$previous, $previous.'.preview.jpg']);
            }
        }

        $episode->update($attributes);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Épisode enregistré.']);

        return to_route('episodes.edit', $episode);
    }

    public function destroy(Episode $episode): RedirectResponse
    {
        $this->authorize('delete', $episode);

        $series = $episode->series;
        $episode->delete();

        return to_route('series.show', $series);
    }
}
