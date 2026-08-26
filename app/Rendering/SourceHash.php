<?php

namespace App\Rendering;

use App\Models\Episode;

class SourceHash
{
    public static function for(Episode $episode): string
    {
        $layout = app(LayoutRegistry::class)->get($episode->series->layout_slug);

        return hash('xxh128', implode(':', [
            $layout->slug,
            $layout->version,
            $episode->series->version,
            $episode->version,
        ]));
    }
}
