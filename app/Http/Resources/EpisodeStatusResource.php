<?php

namespace App\Http\Resources;

use App\Models\Episode;
use App\Models\Render;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read Episode $resource
 */
class EpisodeStatusResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $render = $this->resource->currentRender();
        $status = $this->status($render);

        return [
            'id' => $this->resource->id,
            'number' => $this->resource->number,
            'status' => $status,
            'error' => $status === 'stalled' ? $this->stalledReason() : $render?->error,
            'download_url' => $render?->isDownloadable() ? route('renders.download', $render) : null,
        ];
    }

    private function stalledReason(): string
    {
        return 'Le rendu ne s’est jamais terminé (worker arrêté ou job perdu). Relancez la génération.';
    }

    /**
     * A render row saying "done" whose file is gone is reported as needing
     * generation, never as done: the same isDownloadable() answer the zip and
     * the download route use, so the page can never claim an artefact the rest
     * of the app refuses to hand over.
     */
    private function status(?Render $render): string
    {
        if (! $render) {
            return $this->resource->renders->isEmpty() ? 'missing' : 'stale';
        }

        if ($render->hasStalled()) {
            return 'stalled';
        }

        return match (true) {
            $render->isDownloadable() => 'done',
            $render->status === 'failed' => 'failed',
            $render->status === 'done' => 'missing',
            default => 'pending',
        };
    }
}
