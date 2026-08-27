<?php

namespace App\Http\Controllers;

use App\Actions\CreateEpisodesFromUploads;
use App\Http\Requests\StoreEpisodesRequest;
use App\Models\Episode;
use App\Models\Series;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class EpisodeController extends Controller
{
    public function store(StoreEpisodesRequest $request, Series $series): RedirectResponse
    {
        $this->authorize('update', $series);

        try {
            $episodes = app(CreateEpisodesFromUploads::class)->handle($series, $request->file('backgrounds'));
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors([
                'backgrounds' => 'Une autre importation est en cours sur cette série, réessayez dans un instant.',
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$episodes->count()} épisode(s) ajouté(s).",
        ]);

        return back();
    }

    public function destroy(Episode $episode): RedirectResponse
    {
        $this->authorize('delete', $episode);

        $episode->delete();

        return back();
    }
}
