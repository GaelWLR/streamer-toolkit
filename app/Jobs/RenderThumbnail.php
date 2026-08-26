<?php

namespace App\Jobs;

use App\Models\Episode;
use App\Models\Render;
use App\Rendering\SourceHash;
use App\Rendering\ThumbnailRenderer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderThumbnail implements ShouldQueue
{
    use Queueable;

    public function __construct(public Episode $episode) {}

    public function handle(ThumbnailRenderer $renderer): void
    {
        $render = new Render([
            'episode_id' => $this->episode->id,
            'layout_slug' => $this->episode->series->layout_slug,
        ]);
        $render->source_hash = SourceHash::for($this->episode);
        $render->status = 'pending';
        $render->save();

        try {
            $path = "series/{$this->episode->series_id}/episode-{$this->episode->id}.png";
            Storage::disk('renders')->put($path, $renderer->render($this->episode));

            $render->output_path = $path;
            $render->status = 'done';
            $render->save();
        } catch (Throwable $e) {
            $render->status = 'failed';
            $render->error = $e->getMessage();
            $render->save();

            throw $e;
        }
    }
}
