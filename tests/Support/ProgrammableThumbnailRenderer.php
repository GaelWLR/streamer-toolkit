<?php

namespace Tests\Support;

use App\Rendering\RenderContext;
use App\Rendering\ThumbnailRenderer;

class ProgrammableThumbnailRenderer extends ThumbnailRenderer
{
    /** @var array{overflow: array<int, string>, error: array{zone: string, message: string}|null} */
    public array $status = ['overflow' => [], 'error' => null];

    public string $probePayload = '[]';

    protected function fitStatus(RenderContext $context, string $html): array
    {
        return $this->status;
    }

    protected function probeFonts(array $families): string
    {
        return $this->probePayload;
    }
}
