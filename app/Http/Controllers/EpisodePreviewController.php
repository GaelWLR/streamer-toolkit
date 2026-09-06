<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Rendering\RenderContext;
use Illuminate\Http\Response;

class EpisodePreviewController extends Controller
{
    public function show(Episode $episode): Response
    {
        $this->authorize('view', $episode);

        return response(RenderContext::for($episode)->html());
    }
}
