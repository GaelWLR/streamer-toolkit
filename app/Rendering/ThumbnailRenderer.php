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
                $faces = collect($families)
                    ->map(fn (string $key) => FontCatalog::faceCss($key))
                    ->implode("\n");

                $names = collect($families)
                    ->map(fn (string $key) => FontCatalog::get($key)['name'])
                    ->values();

                $probe = $names
                    ->map(fn (string $name) => "<span style=\"font-family:'{$name}'\">A</span>")
                    ->implode('');

                $result = BrowsershotFactory::make()
                    ->setHtml("<style>{$faces}</style>{$probe}")
                    ->waitForFunction('document.fonts.status === "loaded"', timeout: 10000)
                    ->evaluate(sprintf(
                        'JSON.stringify(%s.filter(f => !document.fonts.check("16px " + f)))',
                        json_encode($names->all())
                    ));

                return json_decode($result, true) ?: [];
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

        $this->assertFit($context, $status);

        return $this->browsershotFor($context, $html)->screenshot();
    }

    /**
     * @param  array{overflow: array<int, string>, error: array{zone: string, message: string}|null}  $status
     */
    private function assertFit(RenderContext $context, array $status): void
    {
        $zoneKeys = array_keys($context->layout->textBoxes);

        if (($error = $status['error'] ?? null) !== null) {
            $zone = $zoneKeys[(int) $error['zone']] ?? $error['zone'];

            throw new AutofitException(
                "Autofit script failed in zone [{$zone}]: {$error['message']}"
            );
        }

        if (! empty($status['overflow'])) {
            $zones = collect($status['overflow'])
                ->map(fn ($index) => $zoneKeys[(int) $index] ?? $index)
                ->implode(', ');

            throw new AutofitException("Text overflowed its box in zone(s): {$zones}");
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

    /**
     * @return array{overflow: array<int, string>, error: array{zone: string, message: string}|null}
     */
    private function fitStatus(RenderContext $context, string $html): array
    {
        return cache()->remember(
            'fit-guard:'.$context->fitSignature(),
            now()->addHour(),
            fn () => json_decode(
                $this->browsershotFor($context, $html)->evaluate(
                    'JSON.stringify({overflow: window.__thumbFitOverflow || [], error: window.__thumbFitError || null})'
                ),
                true
            )
        );
    }
}
