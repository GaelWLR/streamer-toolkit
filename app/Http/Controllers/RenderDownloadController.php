<?php

namespace App\Http\Controllers;

use App\Models\Render;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RenderDownloadController extends Controller
{
    public function show(Render $render): StreamedResponse
    {
        $this->authorize('view', $render->episode);

        abort_unless($render->isDownloadable(), 404);

        return Storage::disk('renders')->download($render->output_path, "episode-{$render->episode->number}.png");
    }
}
