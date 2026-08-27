<?php

namespace App\Http\Resources;

use App\Models\Episode;
use App\Models\Render;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * @property-read Episode $resource
 */
class EpisodeStatusResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $render = $this->resource->currentRender();

        return [
            'id' => $this->resource->id,
            'number' => $this->resource->number,
            'status' => $this->status($render),
            'error' => $render?->error,
            'download_url' => $render?->status === 'done' ? $this->downloadUrl($render) : null,
        ];
    }

    private function downloadUrl(Render $render): ?string
    {
        if (! $render->output_path || ! Storage::disk('renders')->exists($render->output_path)) {
            return null;
        }

        return URL::signedRoute('storage.renders', ['path' => $render->output_path], absolute: false);
    }

    private function status(?Render $render): string
    {
        if (! $render) {
            return $this->resource->renders->isEmpty() ? 'missing' : 'stale';
        }

        return match ($render->status) {
            'done' => 'done',
            'failed' => 'failed',
            default => 'pending',
        };
    }
}
