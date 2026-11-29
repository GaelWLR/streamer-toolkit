<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Support\BackgroundPreview;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EpisodeBackgroundController extends Controller
{
    public function show(Episode $episode, BackgroundPreview $preview): StreamedResponse
    {
        $this->authorize('view', $episode);

        abort_unless(
            $episode->background_path && Storage::disk('backgrounds')->exists($episode->background_path),
            404
        );

        return Storage::disk('backgrounds')->response($preview->generate($episode));
    }
}
