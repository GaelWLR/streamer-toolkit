<?php

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Rendering\AutofitException;
use App\Rendering\FontCatalog;
use App\Rendering\LayoutManifest;
use App\Rendering\LayoutRegistry;
use App\Rendering\SourceHash;
use App\Rendering\ThumbnailRenderer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('backgrounds');
});

function rebuiltManifest(LayoutManifest $layout, ?int $version = null, ?string $view = null, ?array $viewDependencies = null): LayoutManifest
{
    return new LayoutManifest(
        slug: $layout->slug,
        version: $version ?? $layout->version,
        width: $layout->width,
        height: $layout->height,
        textBoxes: $layout->textBoxes,
        colorRoles: $layout->colorRoles,
        fontRoles: $layout->fontRoles,
        view: $view ?? $layout->view,
        viewDependencies: $viewDependencies ?? $layout->viewDependencies,
    );
}

function stubRenderer(int $times = 1): ThumbnailRenderer
{
    $renderer = Mockery::mock(ThumbnailRenderer::class);
    $renderer->shouldReceive('render')->times($times)->andReturn('png-bytes');

    return $renderer;
}

it('changes the source hash when the series theme changes', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $before = SourceHash::for($episode);

    $episode->series->update(['color_roles' => ['accent' => '#000000']]);

    expect(SourceHash::for($episode->fresh()))->not->toBe($before);
});

it('changes the source hash when the episode changes', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $before = SourceHash::for($episode);

    $episode->update(['number' => '14']);

    expect(SourceHash::for($episode->fresh()))->not->toBe($before);
});

it('changes the source hash when the layout version changes', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $before = SourceHash::for($episode);

    $original = app(LayoutRegistry::class)->get($episode->series->layout_slug);

    app()->instance(LayoutRegistry::class, new LayoutRegistry([
        $original->slug => rebuiltManifest($original, version: $original->version + 1),
    ]));

    expect(SourceHash::for($episode->fresh()))->not->toBe($before);
});

it('changes the source hash when the layout view file changes', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $directory = storage_path('framework/testing/layout-views');

    File::ensureDirectoryExists($directory);
    File::put($directory.'/probe.blade.php', 'the first geometry');
    View::addNamespace('layout-under-test', $directory);

    $original = app(LayoutRegistry::class)->get($episode->series->layout_slug);
    app()->instance(LayoutRegistry::class, new LayoutRegistry([
        $original->slug => rebuiltManifest($original, view: 'layout-under-test::probe'),
    ]));

    $before = SourceHash::for($episode);
    File::put($directory.'/probe.blade.php', 'the second geometry');

    try {
        expect(SourceHash::for($episode))->not->toBe($before);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('changes the source hash when a view dependency constant changes', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $original = app(LayoutRegistry::class)->get($episode->series->layout_slug);
    $before = SourceHash::for($episode);

    app()->instance(LayoutRegistry::class, new LayoutRegistry([
        $original->slug => rebuiltManifest($original, viewDependencies: ['ÉPISODE (v2)']),
    ]));

    expect(SourceHash::for($episode->fresh()))->not->toBe($before);
});

it('changes the source hash when a view dependency partial changes', function () {
    // Isolated the same way as the layout-view-file test above: mutates a
    // private, test-owned partial instead of the real, shared
    // thumbnails.partials.autofit file. That file is read by every other
    // test computing a SourceHash for the default layout, so tampering with
    // it in place raced those reads under --parallel and produced an
    // intermittent hash mismatch in unrelated test files.
    $episode = Episode::factory()->for(Series::factory())->create();
    $directory = storage_path('framework/testing/layout-views');

    File::ensureDirectoryExists($directory);
    File::put($directory.'/dependency-probe.blade.php', 'the first partial');
    View::addNamespace('layout-under-test', $directory);

    $original = app(LayoutRegistry::class)->get($episode->series->layout_slug);
    app()->instance(LayoutRegistry::class, new LayoutRegistry([
        $original->slug => rebuiltManifest($original, viewDependencies: ['layout-under-test::dependency-probe']),
    ]));

    $before = SourceHash::for($episode);
    File::put($directory.'/dependency-probe.blade.php', 'the second partial');

    try {
        expect(SourceHash::for($episode))->not->toBe($before);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('changes the source hash when a font file changes', function () {
    // Unlike the layout view above, FontCatalog::path() has no seam to redirect
    // to an isolated fixture: 'anton' is the only registered font and its path
    // is a hardcoded resource_path(), not swappable via the container. This
    // still mutates the real, shared font file in place; the window is as
    // tight as the two hash computations around it allow, but it remains a
    // residual, bounded exposure under --parallel for any other test that
    // computes a real SourceHash concurrently. Closing it fully would need a
    // config- or DI-driven font path resolver in FontCatalog.
    $episode = Episode::factory()->for(Series::factory())->create();
    $path = FontCatalog::path('anton');
    $glyphs = File::get($path);
    $before = SourceHash::for($episode);

    try {
        File::put($path, $glyphs.'tampered');

        expect(SourceHash::for($episode))->not->toBe($before);
    } finally {
        File::put($path, $glyphs);
    }
});

it('marks a render stale once its sources move on', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $render = Render::factory()->for($episode)->create(['source_hash' => SourceHash::for($episode)]);

    expect($episode->currentRender()?->is($render))->toBeTrue();

    $episode->update(['number' => '14']);

    expect($episode->fresh()->load('renders')->currentRender())->toBeNull();
});

it('writes a png to the disk and marks the render done', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->for(
        Series::factory()->create(['title' => 'BLUE PRINCE'])
    )->create();

    (new RenderThumbnail($episode))->handle(app(ThumbnailRenderer::class));

    $render = Render::where('episode_id', $episode->id)->sole();
    expect($render->status)->toBe('done')
        ->and(Storage::disk('renders')->exists($render->output_path))->toBeTrue();
});

it('names the render file after its source hash', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->for(Series::factory())->create();

    (new RenderThumbnail($episode))->handle(stubRenderer());

    expect(Render::sole()->output_path)->toContain(SourceHash::for($episode));
});

it('reuses one row and one file when the same sources are rendered twice', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->for(Series::factory())->create();

    (new RenderThumbnail($episode))->handle(stubRenderer());
    (new RenderThumbnail($episode))->handle(stubRenderer());

    expect(Render::where('episode_id', $episode->id)->count())->toBe(1)
        ->and(Storage::disk('renders')->allFiles())->toHaveCount(1);
});

it('keeps the existing artefact when a same-hash re-render fails', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->for(Series::factory())->create();

    (new RenderThumbnail($episode))->handle(stubRenderer());
    $render = Render::where('episode_id', $episode->id)->sole();
    $path = $render->output_path;

    $renderer = Mockery::mock(ThumbnailRenderer::class);
    $renderer->shouldReceive('render')
        ->once()
        ->andThrow(new AutofitException('Text overflowed its box in zone(s): title'));

    expect(fn () => (new RenderThumbnail($episode))->handle($renderer))
        ->toThrow(AutofitException::class);

    $render = $render->fresh();
    expect($render->status)->toBe('failed')
        ->and($render->output_path)->toBe($path)
        ->and(Storage::disk('renders')->exists($render->output_path))->toBeTrue();
});

it('keeps a row and a file of its own for every source hash', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->for(Series::factory())->create();

    (new RenderThumbnail($episode))->handle(stubRenderer());
    $episode->update(['number' => '14']);
    (new RenderThumbnail($episode))->handle(stubRenderer());

    $renders = Render::where('episode_id', $episode->id)->get();

    expect($renders)->toHaveCount(2)
        ->and($renders->pluck('output_path')->unique())->toHaveCount(2)
        ->and(Storage::disk('renders')->allFiles())->toHaveCount(2);

    $renders->each(fn (Render $render) => expect(Storage::disk('renders')->exists($render->output_path))->toBeTrue());
});

it('refuses a second render row for the same sources', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    Render::factory()->for($episode)->create(['source_hash' => 'deadbeef']);

    Render::factory()->for($episode)->create(['source_hash' => 'deadbeef']);
})->throws(QueryException::class);

it('marks a render failed and records the error when rendering throws', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->for(Series::factory())->create();

    $renderer = Mockery::mock(ThumbnailRenderer::class);
    $renderer->shouldReceive('render')
        ->once()
        ->andThrow(new AutofitException('Text overflowed its box in zone(s): title'));

    expect(fn () => (new RenderThumbnail($episode))->handle($renderer))
        ->toThrow(AutofitException::class);

    $render = Render::where('episode_id', $episode->id)->sole();
    expect($render->status)->toBe('failed')
        ->and($render->error)->toBe('Text overflowed its box in zone(s): title');
});

it('queues a render job for every episode it is dispatched for', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(4))->create();

    $series->episodes->each(fn (Episode $e) => RenderThumbnail::dispatch($e));

    Queue::assertPushed(RenderThumbnail::class, 4);
});
