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
        $hash = SourceHash::for($this->episode);
        $render = $this->renderRow($hash);

        try {
            $path = "series/{$this->episode->series_id}/episode-{$this->episode->id}-{$hash}.png";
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

    private function renderRow(string $hash): Render
    {
        return Render::unguarded(fn () => Render::updateOrCreate(
            [
                'episode_id' => $this->episode->id,
                'source_hash' => $hash,
            ],
            [
                'layout_slug' => $this->episode->series->layout_slug,
                'output_path' => null,
                'status' => 'pending',
                'error' => null,
            ],
        ));
    }
}
