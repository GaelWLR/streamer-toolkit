<?php

namespace App\Rendering;

use App\Models\Episode;
use Spatie\Browsershot\Browsershot;

class ThumbnailRenderer
{
    /**
     * Families the browser could not resolve from the embedded payload.
     *
     * @return array<int, string>
     */
    public function missingFonts(Episode $episode): array
    {
        $families = RenderContext::for($episode)->fontFamilies();
        sort($families);

        return cache()->remember(
            'font-probe:'.md5(implode(',', $families)),
            now()->addHour(),
            function () use ($families) {
                $result = $this->probeFonts($families);
                $decoded = json_decode($result, true);

                if (! is_array($decoded)) {
                    throw new FontMismatchException(
                        'The font probe returned an unusable payload: '.var_export($result, true)
                    );
                }

                return array_values(array_map(strval(...), $decoded));
            }
        );
    }

    public function render(Episode $episode): string
    {
        $context = RenderContext::for($episode);

        if ($missing = $this->missingFonts($episode)) {
            throw new FontMismatchException(
                'Requested font(s) did not load: '.implode(', ', $missing)
            );
        }

        $html = $context->html();

        $status = $this->fitStatus($context, $html);

        $this->assertFit($status);

        return $this->browsershotFor($context, $html)->screenshot();
    }

    /**
     * @return array{overflow: array<int, string>, error: array{zone: string, message: string}|null}
     */
    protected function fitStatus(RenderContext $context, string $html): array
    {
        return cache()->remember(
            'fit-guard:'.$context->fitSignature(),
            now()->addHour(),
            function () use ($context, $html) {
                $result = $this->probeFit($context, $html);
                $decoded = json_decode($result, true);

                if (! is_array($decoded) || ! array_key_exists('overflow', $decoded) || ! array_key_exists('error', $decoded)) {
                    throw new AutofitException(
                        'The autofit probe returned an unusable payload: '.var_export($result, true)
                    );
                }

                return $decoded;
            }
        );
    }

    protected function probeFit(RenderContext $context, string $html): string
    {
        return $this->browsershotFor($context, $html)->evaluate(
            'JSON.stringify({overflow: window.__thumbFitOverflow || [], error: window.__thumbFitError || null})'
        );
    }

    /**
     * @param  array<int, string>  $families
     */
    protected function probeFonts(array $families): string
    {
        $faces = collect($families)
            ->map(fn (string $key) => FontCatalog::faceCss($key))
            ->implode("\n");

        $names = collect($families)
            ->map(fn (string $key) => FontCatalog::get($key)['name'])
            ->values();

        $probe = $names
            ->map(fn (string $name) => "<span style=\"font-family:'{$name}'\">A</span>")
            ->implode('');

        return BrowsershotFactory::make()
            ->setHtml("<style>{$faces}</style>{$probe}")
            ->waitForFunction('document.fonts.status === "loaded"', timeout: 10000)
            ->evaluate(sprintf(
                'JSON.stringify(%s.filter(f => !document.fonts.check("16px " + f)))',
                json_encode($names->all())
            ));
    }

    /**
     * @param  array{overflow: array<int, string>, error: array{zone: string, message: string}|null}  $status
     */
    private function assertFit(array $status): void
    {
        if (($error = $status['error'] ?? null) !== null) {
            throw new AutofitException(
                "Autofit script failed in zone [{$error['zone']}]: {$error['message']}"
            );
        }

        if (! empty($status['overflow'])) {
            throw new AutofitException(
                'Text overflowed its box in zone(s): '.implode(', ', $status['overflow'])
            );
        }
    }

    private function browsershotFor(RenderContext $context, string $html): Browsershot
    {
        return BrowsershotFactory::make()
            ->setHtml($html)
            ->windowSize($context->layout->width, $context->layout->height)
            ->deviceScaleFactor(1)
            ->waitForFunction('window.__thumbFitDone === true', timeout: 10000);
    }
}
