<?php

namespace App\Rendering;

use App\Models\Episode;
use Illuminate\Support\Facades\Storage;

class RenderContext
{
    public const DEFAULT_COLORS = [
        'primary' => '#000000',
        'accent' => '#FFFFFF',
        'outline' => '#000000',
        'text' => '#FFFFFF',
    ];

    public const DEFAULT_FONT = 'anton';

    public const EPISODE_LABEL = 'ÉPISODE';

    private function __construct(
        public readonly Episode $episode,
        public readonly LayoutManifest $layout,
    ) {}

    public static function for(Episode $episode): self
    {
        $layout = app(LayoutRegistry::class)->get($episode->series->layout_slug);

        return new self($episode, $layout);
    }

    /**
     * Deterministic signature of everything the fit script's outcome depends on.
     * A zone only overflows when it declares a max width, so a zone without one
     * contributes just its box and font: its text cannot change the outcome.
     * That keeps the signature stable across a series' episodes, since the only
     * value that varies between them is the episode number, whose zone carries
     * no max width — and whose length EpisodeRequest's `max:8` rule bounds.
     */
    public function fitSignature(): string
    {
        $fontKeys = $this->fontKeys();
        $values = $this->values();

        $zones = collect($this->layout->textBoxes)
            ->map(function (TextBox $box, string $key) use ($fontKeys, $values) {
                $parts = [
                    $box->capHeight,
                    $box->maxWidth ?? '',
                    $box->letterSpacing ?? '',
                    $fontKeys[$box->fontRole] ?? '',
                ];

                if ($box->maxWidth !== null) {
                    array_unshift($parts, $values[$key] ?? '');
                }

                return implode('|', $parts);
            })
            ->implode(';');

        return hash('xxh128', $zones);
    }

    /** @return array<int, string> */
    public function fontFamilies(): array
    {
        return array_values(array_unique($this->fontKeys()));
    }

    public function html(): string
    {
        return view($this->layout->view, [
            'layout' => $this->layout,
            'episode' => $this->episode,
            'colors' => $this->colors(),
            'fontNames' => $this->fontNames(),
            'capRatios' => $this->capRatios(),
            'fontFaces' => $this->fontFaces(),
            'values' => $this->values(),
            'backgroundUri' => $this->backgroundUri(),
            'logoUri' => null,
        ])->render();
    }

    /**
     * No path is a working state: an episode is created empty and filled in
     * later, and its layout must stay judgeable meanwhile. A path pointing at a
     * file that is gone is corruption, and must not be papered over.
     */
    private function backgroundUri(): ?string
    {
        $path = $this->episode->background_path;

        if ($path === null) {
            return null;
        }

        if (! Storage::disk('backgrounds')->exists($path)) {
            throw new MissingBackgroundException(
                "Background image [{$path}] for episode [{$this->episode->id}] is missing from the [backgrounds] disk."
            );
        }

        return 'data:'.Storage::disk('backgrounds')->mimeType($path)
            .';base64,'.base64_encode((string) Storage::disk('backgrounds')->get($path));
    }

    /** @return array<string, float> */
    private function capRatios(): array
    {
        return collect($this->fontKeys())
            ->map(fn (string $key) => FontCatalog::get($key)['capHeightRatio'])
            ->all();
    }

    /** @return array<string, string> */
    private function colors(): array
    {
        $declared = $this->episode->series->color_roles ?? [];

        return collect($this->layout->colorRoles)
            ->mapWithKeys(fn (string $role) => [
                $role => $declared[$role] ?? self::DEFAULT_COLORS[$role] ?? '#FFFFFF',
            ])
            ->all();
    }

    private function fontFaces(): string
    {
        return collect($this->fontKeys())
            ->unique()
            ->map(fn (string $key) => FontCatalog::faceCss($key))
            ->implode("\n");
    }

    /** @return array<string, string> */
    private function fontKeys(): array
    {
        $declared = $this->episode->series->font_roles ?? [];

        return collect($this->layout->fontRoles)
            ->mapWithKeys(fn (string $role) => [$role => $declared[$role] ?? self::DEFAULT_FONT])
            ->all();
    }

    /** @return array<string, string> */
    private function fontNames(): array
    {
        return collect($this->fontKeys())
            ->map(fn (string $key) => FontCatalog::get($key)['name'])
            ->all();
    }

    /** @return array<string, string> */
    private function values(): array
    {
        $source = [
            'title' => $this->episode->series->title,
            'episode_number' => $this->episode->number,
            'label' => self::EPISODE_LABEL,
        ];

        return collect($this->layout->textBoxes)
            ->map(fn (TextBox $box) => $source[$box->field] ?? '')
            ->all();
    }
}
