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

    /** Anything written between double braces, well formed or not. */
    private const ANY_PLACEHOLDER = '/\{\{(.*?)\}\}/s';

    private const NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/';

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

    /**
     * Every placeholder the template names that resolve() will not interpolate,
     * as the author wrote it. A malformed one — `{{ 1number }}`, `{{ a-b }}` —
     * is reported too: it would otherwise be neither refused nor replaced, and
     * would reach YouTube with its braces intact.
     *
     * @return array<int, string>
     */
    public static function unknownVariables(?string $template): array
    {
        if ($template === null) {
            return [];
        }

        preg_match_all(self::PLACEHOLDER, $template, $matches);
        $unknown = array_diff($matches[1], self::VARIABLES);

        preg_match_all(self::ANY_PLACEHOLDER, $template, $loose, PREG_SET_ORDER);

        foreach ($loose as $placeholder) {
            if (preg_match(self::NAME, trim($placeholder[1])) !== 1) {
                $unknown[] = $placeholder[0];
            }
        }

        return array_values(array_unique($unknown));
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
