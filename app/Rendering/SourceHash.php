<?php

namespace App\Rendering;

use App\Models\Episode;
use Illuminate\Support\Facades\View;
use RuntimeException;

class SourceHash
{
    public static function for(Episode $episode): string
    {
        $context = RenderContext::for($episode);
        $layout = $context->layout;

        $fonts = collect($context->fontFamilies())
            ->map(fn (string $key) => self::fileHash(FontCatalog::path($key)))
            ->implode(',');

        $dependencies = collect($layout->viewDependencies)
            ->map(fn (string $dependency) => self::dependencyHash($dependency))
            ->implode(',');

        return hash('xxh128', implode(':', [
            $layout->slug,
            $layout->version,
            self::fileHash(View::getFinder()->find($layout->view)),
            $dependencies,
            $fonts,
            $episode->series->version,
            $episode->version,
        ]));
    }

    private static function dependencyHash(string $dependency): string
    {
        return View::exists($dependency)
            ? self::fileHash(View::getFinder()->find($dependency))
            : hash('xxh128', $dependency);
    }

    private static function fileHash(string $path): string
    {
        $hash = hash_file('xxh128', $path);

        if ($hash === false) {
            throw new RuntimeException("Unable to hash the render source [{$path}].");
        }

        return $hash;
    }
}
