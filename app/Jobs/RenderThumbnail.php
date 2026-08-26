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
        $render = Render::create([
            'episode_id' => $this->episode->id,
            'layout_slug' => $this->episode->series->layout_slug,
            'source_hash' => SourceHash::for($this->episode),
            'status' => 'pending',
        ]);

        try {
            $path = "series/{$this->episode->series_id}/episode-{$this->episode->id}.png";
            Storage::disk('renders')->put($path, $renderer->render($this->episode));

            $render->update(['output_path' => $path, 'status' => 'done']);
        } catch (Throwable $e) {
            $render->update(['status' => 'failed', 'error' => $e->getMessage()]);

            throw $e;
        }
    }
}
