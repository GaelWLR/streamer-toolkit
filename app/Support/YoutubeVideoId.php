<?php

namespace App\Support;

/**
 * Accepts what a user actually has to hand — a full URL copied from the address
 * bar, or the identifier alone — and stores one canonical form.
 */
class YoutubeVideoId
{
    private const ID = '[A-Za-z0-9_-]{11}';

    private const PATTERNS = [
        '#^'.self::ID.'$#',
        '#[?&]v=('.self::ID.')(?:[&\#]|$)#',
        '#youtu\.be/('.self::ID.')(?:[?&\#/]|$)#',
        '#youtube\.com/shorts/('.self::ID.')(?:[?&\#/]|$)#',
    ];

    public static function parse(string $input): ?string
    {
        $input = trim($input);

        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $input, $matches) === 1) {
                return $matches[1] ?? $matches[0];
            }
        }

        return null;
    }
}
