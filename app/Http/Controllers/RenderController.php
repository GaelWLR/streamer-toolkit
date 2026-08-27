<?php

namespace App\Http\Controllers;

use App\Actions\RegenerateSeries;
use App\Http\Resources\EpisodeStatusResource;
use App\Models\Series;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RenderController extends Controller
{
    public function store(Request $request, Series $series): RedirectResponse
    {
        $this->authorize('update', $series);

        $count = app(RegenerateSeries::class)->handle($series, $request->boolean('force'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$count} rendu(s) lancé(s).",
        ]);

        return back();
    }

    public function status(Series $series): JsonResponse
    {
        $this->authorize('view', $series);

        $series->loadMissing('episodes.renders');
        $series->episodes->each(fn ($episode) => $episode->setRelation('series', $series));

        return response()->json([
            'episodes' => EpisodeStatusResource::collection($series->episodes),
        ]);
    }
}
