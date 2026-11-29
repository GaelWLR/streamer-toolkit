<?php

namespace App\Rendering;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;

class FontCatalog
{
    public const FAMILIES = [
        'anton' => [
            'name' => 'Anton',
            'capHeightRatio' => 0.87,
            'file' => 'Anton-Regular.ttf',
        ],
    ];

    /** @return array<string, array{name: string, capHeightRatio: float, file: string}> */
    public static function all(): array
    {
        return self::FAMILIES;
    }

    public static function dataUri(string $key): string
    {
        return cache()->rememberForever(
            "font-data-uri:{$key}",
            fn () => 'data:font/ttf;base64,'.base64_encode(File::get(self::path($key)))
        );
    }

    public static function faceCss(string $key): string
    {
        $font = self::get($key);

        return sprintf(
            "@font-face { font-family: '%s'; src: url('%s') format('truetype'); font-display: block; }",
            $font['name'],
            self::dataUri($key)
        );
    }

    /** @return array{name: string, capHeightRatio: float, file: string} */
    public static function get(string $key): array
    {
        return self::FAMILIES[$key]
            ?? throw new InvalidArgumentException("Unknown font family [{$key}].");
    }

    public static function path(string $key): string
    {
        return resource_path('fonts/'.self::get($key)['file']);
    }
}
