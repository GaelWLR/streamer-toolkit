<?php

namespace App\Http\Controllers;

use App\Actions\CreateEpisodesFromUploads;
use App\Http\Requests\EpisodeRequest;
use App\Models\Episode;
use App\Models\Series;
use App\Support\BackgroundPreview;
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
            'episode' => [
                'id' => $episode->id,
                'number' => $episode->number,
                'background_url' => $this->backgroundUrl($episode),
                'focal_x' => $episode->focal_x,
                'focal_y' => $episode->focal_y,
                'zoom' => $episode->zoom,
                'video_title' => $episode->video_title,
                'video_description' => $episode->video_description,
                'youtube_video_id' => $episode->youtube_video_id,
            ],
            'series' => [
                'id' => $episode->series->id,
                'name' => $episode->series->name,
            ],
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

        $previous = $episode->background_path;
        $previousPreview = $previous === null ? null : BackgroundPreview::pathFor($episode);

        if ($request->hasFile('background')) {
            $attributes['background_path'] = $request->file('background')
                ->store($episode->series->storageDirectory(), 'backgrounds');
        }

        $episode->update($attributes);

        if ($previous !== null && $episode->background_path !== $previous) {
            Storage::disk('backgrounds')->delete([$previous, $previousPreview]);
        }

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

    private function backgroundUrl(Episode $episode): ?string
    {
        if (! $episode->background_path || ! Storage::disk('backgrounds')->exists($episode->background_path)) {
            return null;
        }

        return route('episodes.background', $episode);
    }
}
