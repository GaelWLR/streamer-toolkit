<?php

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Models\User;
use App\Rendering\SourceHash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('backgrounds');
    Storage::fake('renders');
});

it('queues renders for the stale episodes of the signed-in user series', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(2))->create();

    $this->actingAs($series->user)
        ->post(route('series.renders.store', $series))
        ->assertRedirect();

    Queue::assertPushed(RenderThumbnail::class, 2);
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

    expect($response->json('episodes.0.download_url'))->toStartWith('data:image/png;base64,');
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
