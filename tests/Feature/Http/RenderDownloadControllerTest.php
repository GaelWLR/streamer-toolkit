<?php

use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Models\User;
use App\Rendering\LayoutManifest;
use App\Rendering\LayoutRegistry;
use App\Rendering\SourceHash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Isolates SourceHash from the real 'diagonal' layout's view dependency and
    // font files, which other, unrelated test files tamper with and restore
    // under try/finally. Under `--parallel` those files are shared across
    // worker processes, so a hash computed here can race a concurrent
    // write/restore in another worker and intermittently mismatch. Mirrors
    // RenderControllerTest's beforeEach.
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
});

it('downloads one rendered thumbnail', function () {
    Storage::fake('renders');
    $render = Render::factory()->create(['status' => 'done', 'output_path' => 'a.png']);
    Storage::disk('renders')->put('a.png', 'PNGBYTES');

    $this->actingAs($render->episode->series->user)
        ->get(route('renders.download', $render))
        ->assertOk()
        ->assertDownload();
});

it('refuses to download a render that never succeeded', function () {
    $render = Render::factory()->create(['status' => 'failed', 'output_path' => null]);

    $this->actingAs($render->episode->series->user)
        ->get(route('renders.download', $render))
        ->assertNotFound();
});

it('forbids downloading another user render', function () {
    Storage::fake('renders');
    $render = Render::factory()->create(['status' => 'done', 'output_path' => 'a.png']);
    Storage::disk('renders')->put('a.png', 'PNGBYTES');

    $this->actingAs(User::factory()->create())
        ->get(route('renders.download', $render))
        ->assertForbidden();
});

it('forbids downloading another user series as a zip', function () {
    Storage::fake('renders');
    $series = Series::factory()->has(Episode::factory()->count(1))->create();

    $this->actingAs(User::factory()->create())
        ->get(route('series.renders.download', $series))
        ->assertForbidden();
});

it('refuses to zip a series with no downloadable render', function () {
    $series = Series::factory()->has(Episode::factory()->count(2))->create();

    $this->actingAs($series->user)
        ->get(route('series.renders.download', $series))
        ->assertNotFound();
});

it('zips only the current render of an episode, skipping a superseded one', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->create();
    Storage::disk('renders')->put('old.png', 'OLD');
    Storage::disk('renders')->put('new.png', 'NEW');
    Render::factory()->for($episode)->create(['source_hash' => str_repeat('9', 32), 'status' => 'done', 'output_path' => 'old.png']);
    Render::factory()->for($episode)->create(['source_hash' => SourceHash::for($episode), 'status' => 'done', 'output_path' => 'new.png']);

    $response = $this->actingAs($episode->series->user)
        ->get(route('series.renders.download', $episode->series))
        ->assertOk();

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());

    expect($zip->numFiles)->toBe(1)
        ->and($zip->getFromName("episode-{$episode->number}.png"))->toBe('NEW');

    $zip->close();
});

it('zips every current render of a series, excluding superseded ones', function () {
    Storage::fake('renders');
    $series = Series::factory()->has(Episode::factory()->count(2))->create();
    $series->episodes->each(function (Episode $episode) {
        $stalePath = "stale-{$episode->id}.png";
        $currentPath = "current-{$episode->id}.png";
        Storage::disk('renders')->put($stalePath, 'STALE');
        Storage::disk('renders')->put($currentPath, 'CURRENT');
        Render::factory()->for($episode)->create(['source_hash' => str_repeat('9', 32), 'status' => 'done', 'output_path' => $stalePath]);
        Render::factory()->for($episode)->create(['source_hash' => SourceHash::for($episode), 'status' => 'done', 'output_path' => $currentPath]);
    });

    $response = $this->actingAs($series->user)
        ->get(route('series.renders.download', $series))
        ->assertOk()
        ->assertHeader('content-type', 'application/zip');

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());

    expect($zip->numFiles)->toBe(2);

    $series->episodes->each(function (Episode $episode) use ($zip) {
        expect($zip->getFromName("episode-{$episode->number}.png"))->toBe('CURRENT');
    });

    $zip->close();
});
