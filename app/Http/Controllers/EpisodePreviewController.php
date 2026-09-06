<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Rendering\MissingBackgroundException;
use App\Rendering\RenderContext;
use Illuminate\Http\Response;

class EpisodePreviewController extends Controller
{
    /**
     * A background file that has vanished is corruption the render must refuse,
     * but the editor is not the render: failing here would leave the iframe on
     * a raw 500 that publishes no framing metrics, so the drag would do nothing
     * at all and say nothing either.
     */
    public function show(Episode $episode): Response
    {
        $this->authorize('view', $episode);

        $context = RenderContext::for($episode);

        try {
            return response($context->html());
        } catch (MissingBackgroundException) {
            return response(view('episodes.missing-background', [
                'canvasWidth' => $context->layout->width,
                'canvasHeight' => $context->layout->height,
            ])->render());
        }
    }
}
