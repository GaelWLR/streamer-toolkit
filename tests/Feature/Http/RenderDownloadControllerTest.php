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

    $response = $this->actingAs($render->episode->series->user)
        ->get(route('renders.download', $render))
        ->assertOk()
        ->assertDownload("episode-{$render->episode->number}.png");

    expect($response->streamedContent())->toBe('PNGBYTES');
});

it('refuses to download a done render whose file has vanished from the disk', function () {
    Storage::fake('renders');
    $render = Render::factory()->create(['status' => 'done', 'output_path' => 'gone.png']);

    $this->actingAs($render->episode->series->user)
        ->get(route('renders.download', $render))
        ->assertNotFound();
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

it('zips the render matching the current hash, not another done render for the same episode', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->create();
    Storage::disk('renders')->put('old.png', 'OLD');
    Storage::disk('renders')->put('new.png', 'NEW');
    // The current row is created first so it also holds the LOWEST id: a
    // recency-based selection would take the stale row below and ship 'OLD'.
    Render::factory()->for($episode)->create(['source_hash' => SourceHash::for($episode), 'status' => 'done', 'output_path' => 'new.png']);
    Render::factory()->for($episode)->create(['source_hash' => str_repeat('9', 32), 'status' => 'done', 'output_path' => 'old.png']);

    $response = $this->actingAs($episode->series->user)
        ->get(route('series.renders.download', $episode->series))
        ->assertOk();

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());

    expect($zip->numFiles)->toBe(1)
        ->and($zip->getFromName("episode-{$episode->number}.png"))->toBe('NEW');

    $zip->close();
});

it('excludes an episode whose current render failed, even though an earlier render is done', function () {
    // The key distinction from recency-based selection: sorting by id and
    // taking the first downloadable render would skip this failed row (the
    // most recent) and fall back to the older done one below it, silently
    // shipping a superseded thumbnail. Selecting by current hash instead
    // finds this failed row is the current one and excludes the episode.
    Storage::fake('renders');
    $episode = Episode::factory()->create();
    Storage::disk('renders')->put('old.png', 'OLD');
    Render::factory()->for($episode)->create(['source_hash' => str_repeat('9', 32), 'status' => 'done', 'output_path' => 'old.png']);
    Render::factory()->for($episode)->create(['source_hash' => SourceHash::for($episode), 'status' => 'failed', 'output_path' => null]);

    $this->actingAs($episode->series->user)
        ->get(route('series.renders.download', $episode->series))
        ->assertNotFound();
});

it('excludes an episode whose only render is at a stale hash', function () {
    // Recency-based selection would include this render: it is done and its
    // file exists, and it is the only row there is. Currency-based selection
    // excludes it because it does not match the episode's current hash.
    Storage::fake('renders');
    $episode = Episode::factory()->create();
    Storage::disk('renders')->put('old.png', 'OLD');
    Render::factory()->for($episode)->create(['source_hash' => str_repeat('9', 32), 'status' => 'done', 'output_path' => 'old.png']);

    $this->actingAs($episode->series->user)
        ->get(route('series.renders.download', $episode->series))
        ->assertNotFound();
});

it('zips the current episodes and lists the excluded ones with their reason in a manifest', function () {
    Storage::fake('renders');
    $series = Series::factory()->has(Episode::factory()->count(3))->create();
    [$current, $failed, $stale] = $series->episodes;

    Storage::disk('renders')->put('current.png', 'CURRENT');
    Render::factory()->for($current)->create(['source_hash' => SourceHash::for($current), 'status' => 'done', 'output_path' => 'current.png']);

    Storage::disk('renders')->put('failed-old.png', 'OLD');
    Render::factory()->for($failed)->create(['source_hash' => str_repeat('9', 32), 'status' => 'done', 'output_path' => 'failed-old.png']);
    Render::factory()->for($failed)->create(['source_hash' => SourceHash::for($failed), 'status' => 'failed', 'error' => 'boom', 'output_path' => null]);

    Storage::disk('renders')->put('stale.png', 'STALE');
    Render::factory()->for($stale)->create(['source_hash' => str_repeat('9', 32), 'status' => 'done', 'output_path' => 'stale.png']);

    $response = $this->actingAs($series->user)
        ->get(route('series.renders.download', $series))
        ->assertOk()
        ->assertHeader('content-type', 'application/zip');

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());

    expect($zip->numFiles)->toBe(2)
        ->and($zip->getFromName("episode-{$current->number}.png"))->toBe('CURRENT')
        ->and($zip->getFromName("episode-{$failed->number}.png"))->toBeFalse()
        ->and($zip->getFromName("episode-{$stale->number}.png"))->toBeFalse();

    $manifest = $zip->getFromName('manifest.txt');

    expect($manifest)
        ->toContain("Épisode {$failed->number}")
        ->toContain('boom')
        ->toContain("Épisode {$stale->number}")
        ->toContain('obsolète');

    $zip->close();
});

it('omits the manifest when every episode is current', function () {
    Storage::fake('renders');
    $series = Series::factory()->has(Episode::factory()->count(2))->create();
    $series->episodes->each(function (Episode $episode) {
        $path = "e{$episode->id}.png";
        Storage::disk('renders')->put($path, 'PNGBYTES');
        Render::factory()->for($episode)->create(['source_hash' => SourceHash::for($episode), 'status' => 'done', 'output_path' => $path]);
    });

    $response = $this->actingAs($series->user)
        ->get(route('series.renders.download', $series))
        ->assertOk();

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());

    expect($zip->numFiles)->toBe(2)
        ->and($zip->getFromName('manifest.txt'))->toBeFalse();

    $zip->close();
});

it('lists a stalled episode in the manifest with the reason it never finished', function () {
    Storage::fake('renders');
    $series = Series::factory()->has(Episode::factory()->count(2))->create();
    [$current, $stalled] = $series->episodes;

    Storage::disk('renders')->put('current.png', 'CURRENT');
    Render::factory()->for($current)->create(['source_hash' => SourceHash::for($current), 'status' => 'done', 'output_path' => 'current.png']);
    Render::factory()->for($stalled)->create([
        'source_hash' => SourceHash::for($stalled),
        'status' => 'pending',
        'updated_at' => now()->subMinutes(Render::PENDING_TIMEOUT_MINUTES + 1),
    ]);

    $response = $this->actingAs($series->user)
        ->get(route('series.renders.download', $series))
        ->assertOk();

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());

    expect($zip->getFromName('manifest.txt'))
        ->toContain("Épisode {$stalled->number}")
        ->toContain("ne s'est jamais terminé");

    $zip->close();
});
