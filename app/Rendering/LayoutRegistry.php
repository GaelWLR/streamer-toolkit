<?php

namespace App\Rendering;

use InvalidArgumentException;

class LayoutRegistry
{
    /** @return array<string, LayoutManifest> */
    public static function all(): array
    {
        return [
            'diagonal' => new LayoutManifest(
                slug: 'diagonal',
                version: 1,
                width: 1280,
                height: 720,
                textBoxes: [
                    'title' => new TextBox('title', 'display', 'accent', 27, 32, 92, 480),
                    'label' => new TextBox('label', 'label', 'text', 27, 150, 37),
                    'number' => new TextBox('episode_number', 'display', 'accent', 183, 165, 115),
                ],
                colorRoles: ['primary', 'accent', 'outline', 'text'],
                fontRoles: ['display', 'label'],
                view: 'thumbnails.diagonal',
            ),
        ];
    }

    public static function get(string $slug): LayoutManifest
    {
        return self::all()[$slug]
            ?? throw new InvalidArgumentException("Unknown layout [{$slug}].");
    }
}
