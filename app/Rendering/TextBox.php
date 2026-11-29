<?php

namespace App\Rendering;

readonly class TextBox
{
    public function __construct(
        public string $field,
        public string $fontRole,
        public string $colorRole,
        public int $x,
        public int $y,
        public int $capHeight,
        public ?int $maxWidth = null,
        public ?float $letterSpacing = null,
    ) {}
}
