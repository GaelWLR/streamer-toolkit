<?php

use App\Models\Episode;
use App\Models\Series;
use App\Rendering\AutofitException;
use App\Rendering\FontMismatchException;
use App\Rendering\LayoutRegistry;
use App\Rendering\MissingBackgroundException;
use App\Rendering\RenderContext;
use App\Rendering\ThumbnailRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ProgrammableThumbnailRenderer;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('backgrounds');

    $this->episode = Episode::factory()->for(
        Series::factory()->create([
            'title' => 'BLUE PRINCE',
            'layout_slug' => 'diagonal',
            'color_roles' => ['primary' => 'rgb(43 41 143)', 'accent' => '#FF9D5C', 'outline' => '#000000', 'text' => '#FFFFFF'],
            'font_roles' => ['display' => 'anton', 'label' => 'anton'],
        ])
    )->create(['number' => '13']);
});

it('renders at the layout canvas size', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    [$w, $h] = getimagesizefromstring($png);
    expect($w)->toBe(1280)->and($h)->toBe(720);
});

it('paints the frame in the accent role', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    expect(pixel($png, 2, 360))->toBe('#FF9D5C')
        ->and(pixel($png, 640, 2))->toBe('#FF9D5C');
});

it('paints the diagonal surfaces on the correct side of the edge', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    // x = 769.7 - 1.5254*y ; at y=400 the edge sits at x≈159
    expect(pixel($png, 140, 400))->not->toBe(pixel($png, 180, 400));
});

it('paints the default primary when the series omits the role', function () {
    $this->episode->series->update(['color_roles' => ['accent' => '#FF9D5C']]);

    $png = app(ThumbnailRenderer::class)->render($this->episode->fresh());

    expectPixelClose(
        pixel($png, 100, 300),
        composite(RenderContext::DEFAULT_COLORS['primary'], 0.94, backgroundPixel('grid-tall.png', 100, 300, 50, 50, 1.0))
    );
});

it('reports no missing font for a family the catalog embeds', function () {
    expect(app(ThumbnailRenderer::class)->missingFonts($this->episode))->toBe([]);
});

it('fails loudly when the font probe returns an unusable payload', function (string $payload) {
    $renderer = new ProgrammableThumbnailRenderer;
    $renderer->probePayload = $payload;

    expect(fn () => $renderer->missingFonts($this->episode))
        ->toThrow(FontMismatchException::class, 'The font probe returned an unusable payload');
})->with(['', 'null', 'false', '<html>crashed</html>', '"Anton"']);

it('refuses to render when the probe names a family the browser did not resolve', function () {
    $renderer = new ProgrammableThumbnailRenderer;
    $renderer->probePayload = '["Anton"]';

    expect($renderer->missingFonts($this->episode))->toBe(['Anton'])
        ->and(fn () => $renderer->render($this->episode))
        ->toThrow(FontMismatchException::class, 'Requested font(s) did not load: Anton');
});

it('fails loudly when the autofit probe returns an unusable payload', function (string $payload) {
    $renderer = new ProgrammableThumbnailRenderer;
    $renderer->fitPayload = $payload;

    expect(fn () => $renderer->render($this->episode))
        ->toThrow(AutofitException::class, 'The autofit probe returned an unusable payload');
})->with(['', 'null', 'false', '<html>crashed</html>', '"pending"', '{"overflow": []}', '{"error": null}']);

it('tags every text zone with its layout key', function () {
    $html = RenderContext::for($this->episode)->html();

    foreach (array_keys(app(LayoutRegistry::class)->get('diagonal')->textBoxes) as $key) {
        expect($html)->toContain('data-zone="'.$key.'"');
    }
});

it('names the overflowing zone by its layout key', function () {
    $renderer = new ProgrammableThumbnailRenderer;
    $renderer->status = ['overflow' => ['number'], 'error' => null];

    expect(fn () => $renderer->render($this->episode))
        ->toThrow(AutofitException::class, 'Text overflowed its box in zone(s): number');
});

it('names the failing zone by its layout key', function () {
    $renderer = new ProgrammableThumbnailRenderer;
    $renderer->status = ['overflow' => [], 'error' => ['zone' => 'number', 'message' => 'boom']];

    expect(fn () => $renderer->render($this->episode))
        ->toThrow(AutofitException::class, 'Autofit script failed in zone [number]: boom');
});

it('applies the box letter spacing to the title zone', function () {
    $html = RenderContext::for($this->episode)->html();

    expect($html)->toContain('letter-spacing: 0.42px');
});

it('fails loudly with the offending zone named when the autofit correction cannot converge', function () {
    $episode = Episode::factory()->for(
        Series::factory()->create([
            'title' => str_repeat('A', 1200),
            'layout_slug' => 'diagonal',
        ])
    )->create();

    expect(fn () => app(ThumbnailRenderer::class)->render($episode))
        ->toThrow(AutofitException::class, 'Text overflowed its box in zone(s): title');
});

it('renders an episode that has no background image at all', function () {
    $series = Series::factory()->create([
        'title' => 'SANS IMAGE',
        'color_roles' => ['primary' => '#2B298F', 'accent' => '#FF9D5C', 'outline' => '#000000', 'text' => '#FFFFFF'],
    ]);
    $episode = Episode::factory()->for($series)->withoutBackground()->create(['number' => '4']);

    $png = app(ThumbnailRenderer::class)->render($episode);

    [$width, $height] = getimagesizefromstring($png);

    // The frame is 6px wide on a 1280x720 canvas, so it owns x in [0,5] and
    // [1274,1279]. (1000, 100) falls outside both diagonal shapes, leaving the
    // layout's own black backdrop where the image would have been.
    expect([$width, $height])->toBe([1280, 720])
        ->and(pixel($png, 1277, 360))->toBe('#FF9D5C')
        ->and(pixel($png, 1000, 100))->toBe('#000000');
});

it('still fails loudly when the background path points at a missing file', function () {
    $episode = Episode::factory()->create(['background_path' => 'episodes/gone.png']);

    expect(fn () => app(ThumbnailRenderer::class)->render($episode))
        ->toThrow(MissingBackgroundException::class);
});

it('keeps the fit signature stable when only the episode number changes', function () {
    $series = Series::factory()->create();
    $first = Episode::factory()->for($series)->create(['number' => '1']);
    $second = Episode::factory()->for($series)->create(['number' => '148']);

    // The number zone has no max width, so it cannot overflow and stays out of the signature.
    expect(RenderContext::for($first)->fitSignature())
        ->toBe(RenderContext::for($second)->fitSignature());
});
