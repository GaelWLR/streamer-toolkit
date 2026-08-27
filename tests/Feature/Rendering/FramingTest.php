<?php

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Rendering\LayoutManifest;
use App\Rendering\LayoutRegistry;
use App\Rendering\MissingBackgroundException;
use App\Rendering\RenderContext;
use App\Rendering\ThumbnailRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('backgrounds');
});

function framed(string $fixture, int $focalX, int $focalY, float $zoom): Episode
{
    return Episode::factory()
        ->for(Series::factory()->state(['title' => 'MON JEU']))
        ->framedWith($fixture, $focalX, $focalY, $zoom)
        ->create();
}

/**
 * Only for tests here that expect a MissingBackgroundException before any
 * pixel is produced: they never inspect rendered output, so they gain
 * nothing from the real font and view-dependency files and lose nothing by
 * not reading them. Isolating them removes their exposure to the race
 * described in RenderBatchTest, where those same shared files are mutated
 * in place by a hash test running concurrently under --parallel. The pixel
 * comparison tests below this are NOT isolated: they need the real font to
 * render faithfully, so they keep the (bounded, documented) exposure.
 */
function isolateFromSharedRenderAssets(): void
{
    app()->instance(LayoutRegistry::class, new LayoutRegistry([
        'diagonal' => new LayoutManifest(
            slug: 'diagonal',
            version: 1,
            width: 1280,
            height: 720,
            textBoxes: [],
            colorRoles: [],
            fontRoles: [],
            view: 'thumbnails.diagonal',
            viewDependencies: [],
        ),
    ]));
}

it('refuses to render an episode that declares no background', function () {
    isolateFromSharedRenderAssets();
    $episode = Episode::factory()->for(Series::factory())->withoutBackground()->create();

    expect(fn () => RenderContext::for($episode)->html())
        ->toThrow(MissingBackgroundException::class, 'declares no background image');
});

it('refuses to render when the background file is gone from the disk', function () {
    isolateFromSharedRenderAssets();
    $episode = Episode::factory()->for(Series::factory())->create();
    Storage::disk('backgrounds')->delete($episode->background_path);

    expect(fn () => RenderContext::for($episode)->html())
        ->toThrow(MissingBackgroundException::class, 'is missing from the [backgrounds] disk');
});

it('marks the render failed rather than shipping a black thumbnail', function () {
    isolateFromSharedRenderAssets();
    Storage::fake('renders');
    $episode = Episode::factory()->for(Series::factory())->withoutBackground()->create();

    expect(fn () => (new RenderThumbnail($episode))->handle(app(ThumbnailRenderer::class)))
        ->toThrow(MissingBackgroundException::class);

    expect(Render::sole()->status)->toBe('failed')
        ->and(Storage::disk('renders')->allFiles())->toBeEmpty();
});

it('covers the canvas with the episode background', function () {
    $png = app(ThumbnailRenderer::class)->render(framed('grid-tall.png', 50, 50, 1.0));

    expect(pixel($png, 1100, 100))->toBe(backgroundPixel('grid-tall.png', 1100, 100, 50, 50, 1.0));
});

it('crops a tall background from its vertical focal point', function () {
    $top = app(ThumbnailRenderer::class)->render(framed('grid-tall.png', 50, 0, 1.0));
    $bottom = app(ThumbnailRenderer::class)->render(framed('grid-tall.png', 50, 100, 1.0));

    expect(pixel($top, 1100, 200))->toBe(backgroundPixel('grid-tall.png', 1100, 200, 50, 0, 1.0))
        ->and(pixel($bottom, 1100, 200))->toBe(backgroundPixel('grid-tall.png', 1100, 200, 50, 100, 1.0))
        ->and(pixel($top, 1100, 200))->not->toBe(pixel($bottom, 1100, 200));
});

it('crops a wide background from its horizontal focal point', function () {
    $left = app(ThumbnailRenderer::class)->render(framed('grid-wide.png', 0, 50, 1.0));
    $right = app(ThumbnailRenderer::class)->render(framed('grid-wide.png', 100, 50, 1.0));

    expect(pixel($left, 1150, 100))->toBe(backgroundPixel('grid-wide.png', 1150, 100, 0, 50, 1.0))
        ->and(pixel($right, 1150, 100))->toBe(backgroundPixel('grid-wide.png', 1150, 100, 100, 50, 1.0))
        ->and(pixel($left, 1150, 100))->not->toBe(pixel($right, 1150, 100));
});

it('keeps the focal point in place as the zoom rises', function () {
    $png = app(ThumbnailRenderer::class)->render(framed('grid-tall.png', 85, 15, 2.0));

    $anchored = backgroundPixel('grid-tall.png', 1088, 108, 85, 15, 2.0);
    $drifted = backgroundPixel('grid-tall.png', 1088, 108, 85, 15, 2.0, originX: 640, originY: 360);

    expect($anchored)->not->toBe($drifted)
        ->and(pixel($png, 1088, 108))->toBe($anchored);
});

it('magnifies the background as the zoom rises', function () {
    $near = app(ThumbnailRenderer::class)->render(framed('grid-tall.png', 50, 50, 1.0));
    $far = app(ThumbnailRenderer::class)->render(framed('grid-tall.png', 50, 50, 2.0));

    expect(pixel($far, 1100, 100))->toBe(backgroundPixel('grid-tall.png', 1100, 100, 50, 50, 2.0))
        ->and(pixel($near, 1100, 100))->not->toBe(pixel($far, 1100, 100));
});
