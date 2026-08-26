<?php

namespace App\Rendering;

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

    public static function all(): array
    {
        return self::FAMILIES;
    }

    public static function dataUri(string $key): string
    {
        $font = self::get($key);

        return cache()->rememberForever(
            "font-data-uri:{$key}",
            fn () => 'data:font/ttf;base64,'.base64_encode(
                file_get_contents(resource_path('fonts/'.$font['file']))
            )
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

    public static function get(string $key): array
    {
        return self::FAMILIES[$key]
            ?? throw new InvalidArgumentException("Unknown font family [{$key}].");
    }
}
