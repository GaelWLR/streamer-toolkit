<?php

namespace App\Http\Resources;

use App\Models\Episode;
use App\Models\Render;
use App\Rendering\SourceHash;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @property-read Episode $resource
 */
class EpisodeStatusResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $render = $this->currentRender();

        return [
            'id' => $this->resource->id,
            'number' => $this->resource->number,
            'background_url' => $this->dataUri('backgrounds', $this->resource->background_path),
            'status' => $this->status($render),
            'error' => $render?->error,
            'download_url' => $render?->status === 'done' ? $this->dataUri('renders', $render->output_path) : null,
        ];
    }

    private function currentRender(): ?Render
    {
        $hash = SourceHash::for($this->resource);

        return $this->resource->renders->first(fn (Render $render) => $render->source_hash === $hash);
    }

    private function dataUri(string $disk, ?string $path): ?string
    {
        if (! $path || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        return 'data:'.Storage::disk($disk)->mimeType($path)
            .';base64,'.base64_encode((string) Storage::disk($disk)->get($path));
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
