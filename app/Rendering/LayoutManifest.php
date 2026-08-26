<?php

namespace App\Rendering;

readonly class LayoutManifest
{
    /**
     * @param  array<string, TextBox>  $textBoxes
     * @param  array<int, string>  $colorRoles
     * @param  array<int, string>  $fontRoles
     */
    public function __construct(
        public string $slug,
        public int $version,
        public int $width,
        public int $height,
        public array $textBoxes,
        public array $colorRoles,
        public array $fontRoles,
        public string $view,
    ) {}
}
