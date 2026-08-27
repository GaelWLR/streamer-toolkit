<?php

namespace Tests\Support;

use App\Rendering\RenderContext;
use App\Rendering\ThumbnailRenderer;

class ProgrammableThumbnailRenderer extends ThumbnailRenderer
{
    public ?string $fitPayload = null;

    public string $probePayload = '[]';

    /** @var array{overflow: array<int, string>, error: array{zone: string, message: string}|null}|null */
    public ?array $status = null;

    protected function fitStatus(RenderContext $context, string $html): array
    {
        return $this->status ?? parent::fitStatus($context, $html);
    }

    protected function probeFit(RenderContext $context, string $html): string
    {
        return $this->fitPayload ?? parent::probeFit($context, $html);
    }

    protected function probeFonts(array $families): string
    {
        return $this->probePayload;
    }
}
