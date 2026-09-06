<?php

namespace App\Support;

use App\Models\Episode;

/**
 * The series carries a template; an episode carries an override taken verbatim.
 * An override is a final value, never a second template — that is what lets the
 * form show either a fixed string or the template's result, with no third case.
 */
class VideoMetadata
{
    /** @var array<int, string> */
    public const VARIABLES = ['number'];

    private const PLACEHOLDER = '/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*\}\}/';

    public static function description(Episode $episode): ?string
    {
        return self::resolve(
            $episode->video_description,
            $episode->series->video_description_template,
            $episode,
        );
    }

    public static function title(Episode $episode): ?string
    {
        return self::resolve(
            $episode->video_title,
            $episode->series->video_title_template,
            $episode,
        );
    }

    /** @return array<int, string> */
    public static function unknownVariables(?string $template): array
    {
        if ($template === null) {
            return [];
        }

        preg_match_all(self::PLACEHOLDER, $template, $matches);

        return array_values(array_unique(array_diff($matches[1], self::VARIABLES)));
    }

    private static function resolve(?string $override, ?string $template, Episode $episode): ?string
    {
        if ($override !== null && $override !== '') {
            return $override;
        }

        if ($template === null || $template === '') {
            return null;
        }

        return (string) preg_replace_callback(
            self::PLACEHOLDER,
            fn (array $matches) => self::value($matches[1], $episode),
            $template,
        );
    }

    private static function value(string $variable, Episode $episode): string
    {
        return match ($variable) {
            'number' => $episode->number,
            default => '',
        };
    }
}
