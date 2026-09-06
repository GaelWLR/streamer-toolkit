<?php

namespace App\Rendering;

use InvalidArgumentException;

class LayoutRegistry
{
    /** @param array<string, LayoutManifest> $layouts */
    public function __construct(private readonly array $layouts) {}

    public static function default(): self
    {
        return new self([
            'diagonal' => new LayoutManifest(
                slug: 'diagonal',
                version: 1,
                width: 1280,
                height: 720,
                textBoxes: [
                    'title' => new TextBox('title', 'display', 'accent', 27, 32, 92, 480, 0.42),
                    'label' => new TextBox('label', 'label', 'text', 27, 150, 37),
                    'number' => new TextBox('episode_number', 'display', 'accent', 183, 165, 115),
                ],
                colorRoles: ['primary', 'accent', 'outline', 'text'],
                fontRoles: ['display', 'label'],
                view: 'thumbnails.diagonal',
                viewDependencies: [
                    'thumbnails.partials.autofit',
                    'thumbnails.partials.framing',
                    RenderContext::EPISODE_LABEL,
                ],
            ),
        ]);
    }

    /** @return array<string, LayoutManifest> */
    public function all(): array
    {
        return $this->layouts;
    }

    public function get(string $slug): LayoutManifest
    {
        return $this->layouts[$slug]
            ?? throw new InvalidArgumentException("Unknown layout [{$slug}].");
    }
}
