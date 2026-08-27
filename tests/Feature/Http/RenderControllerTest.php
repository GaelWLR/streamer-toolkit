<?php

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Models\User;
use App\Rendering\LayoutManifest;
use App\Rendering\LayoutRegistry;
use App\Rendering\SourceHash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('backgrounds');
    Storage::fake('renders');
    Storage::disk('renders')->put('x.png', 'PNGBYTES');

    // Isolates SourceHash from the real 'diagonal' layout's view dependency and
    // font files, which other, unrelated test files (RenderBatchTest) tamper
    // with and restore under try/finally. Under `--parallel` those files are
    // shared across worker processes, so a hash computed here can race a
    // concurrent write/restore in another worker and intermittently mismatch.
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

it('queues renders for the stale episodes of the signed-in user series', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(2))->create();
    $episodes = $series->episodes;

    $this->actingAs($series->user)
        ->post(route('series.renders.store', $series))
        ->assertRedirect();

    Queue::assertPushed(RenderThumbnail::class, 2);
    Queue::assertPushed(RenderThumbnail::class, fn (RenderThumbnail $job) => $job->episode->is($episodes[0]));
    Queue::assertPushed(RenderThumbnail::class, fn (RenderThumbnail $job) => $job->episode->is($episodes[1]));
});

it('marks a newly queued episode pending before any worker runs it', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(2))->create();

    $this->actingAs($series->user)
        ->post(route('series.renders.store', $series))
        ->assertRedirect();

    $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'pending')
        ->assertJsonPath('episodes.1.status', 'pending');
});

it('does not re-queue an episode whose render is already pending', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();

    $this->actingAs($series->user)->post(route('series.renders.store', $series))->assertRedirect();
    $this->actingAs($series->user)->post(route('series.renders.store', $series))->assertRedirect();

    Queue::assertPushed(RenderThumbnail::class, 1);
});

it('forces every episode to re-render when asked', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(2))->create();
    $series->episodes->each(fn (Episode $e) => Render::factory()->for($e)->create([
        'source_hash' => SourceHash::for($e), 'status' => 'done', 'output_path' => 'x.png',
    ]));

    $this->actingAs($series->user)
        ->post(route('series.renders.store', $series), ['force' => true])
        ->assertRedirect();

    Queue::assertPushed(RenderThumbnail::class, 2);
});

it('forbids queuing renders for another user series', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();

    $this->actingAs(User::factory()->create())
        ->post(route('series.renders.store', $series))
        ->assertForbidden();

    Queue::assertNothingPushed();
});

it('reports a missing status for an episode with no render at all', function () {
    $series = Series::factory()->has(Episode::factory())->create();

    $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'missing')
        ->assertJsonPath('episodes.0.download_url', null);
});

it('reports a done status with a download url once the render succeeds', function () {
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Storage::disk('renders')->put('x.png', 'binary-png-bytes');
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'done',
        'output_path' => 'x.png',
    ]);

    $response = $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'done');

    $downloadUrl = $response->json('episodes.0.download_url');
    expect($downloadUrl)->not->toBeNull()->not->toStartWith('data:');

    $this->get($downloadUrl)->assertOk();
});

it('reports a pending status while a render is queued', function () {
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'pending',
    ]);

    $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'pending');
});

it('reports a stale status when the only render predates the current hash', function () {
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => 'outdated-hash',
        'status' => 'done',
        'output_path' => 'x.png',
    ]);

    $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'stale');
});

it('carries the failure reason in full rather than a generic message', function () {
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'failed',
        'error' => 'Text overflows its box in zone [title].',
    ]);

    $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'failed')
        ->assertJsonPath('episodes.0.error', 'Text overflows its box in zone [title].')
        ->assertJsonPath('episodes.0.download_url', null);
});

it('forbids viewing render status for another user series', function () {
    $series = Series::factory()->has(Episode::factory())->create();

    $this->actingAs(User::factory()->create())
        ->getJson(route('series.renders.status', $series))
        ->assertForbidden();
});

it('reports a render pending past the timeout as stalled, with a reason', function () {
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'pending',
        'updated_at' => now()->subMinutes(Render::PENDING_TIMEOUT_MINUTES + 1),
    ]);

    $response = $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'stalled');

    expect($response->json('episodes.0.error'))->toContain('Relancez la génération');
});

it('still reports a freshly queued render as pending', function () {
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'pending',
        'updated_at' => now()->subMinutes(Render::PENDING_TIMEOUT_MINUTES - 1),
    ]);

    $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'pending');
});

it('reports a done render whose file has vanished as needing generation, not as done', function () {
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'done',
        'output_path' => 'gone.png',
    ]);

    $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'missing')
        ->assertJsonPath('episodes.0.download_url', null);
});

it('keeps the download link on a good render while a forced re-render is queued', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'done',
        'output_path' => 'x.png',
    ]);

    $this->actingAs($series->user)
        ->post(route('series.renders.store', $series), ['force' => true])
        ->assertRedirect();

    $response = $this->actingAs($series->user)->getJson(route('series.renders.status', $series))
        ->assertOk()
        ->assertJsonPath('episodes.0.status', 'done');

    expect($response->json('episodes.0.download_url'))->not->toBeNull();
});
