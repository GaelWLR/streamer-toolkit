<?php

use App\Actions\RegenerateSeries;
use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Rendering\SourceHash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('queues nothing when every episode is already rendered at the current hash', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(2))->create();
    $series->episodes->each(fn (Episode $e) => Render::factory()->for($e)->create([
        'source_hash' => SourceHash::for($e), 'status' => 'done', 'output_path' => 'x.png',
    ]));

    expect(app(RegenerateSeries::class)->handle($series))->toBe(0);
    Queue::assertNothingPushed();
});

it('queues only the episodes whose render is stale', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(3))->create();
    $series->episodes->each(fn (Episode $e) => Render::factory()->for($e)->create([
        'source_hash' => SourceHash::for($e), 'status' => 'done', 'output_path' => 'x.png',
    ]));

    $moved = $series->episodes->first();
    $moved->update(['number' => '99']);

    expect(app(RegenerateSeries::class)->handle($series->fresh()))->toBe(1);
    Queue::assertPushed(RenderThumbnail::class, 1);
});

it('queues an episode that has never been rendered', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(2))->create();

    expect(app(RegenerateSeries::class)->handle($series))->toBe(2);
    Queue::assertPushed(RenderThumbnail::class, 2);
});

it('re-queues a failed render even though its hash matches', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode), 'status' => 'failed', 'output_path' => null,
    ]);

    expect(app(RegenerateSeries::class)->handle($series))->toBe(1);
});

it('reports each episode status, carrying the failure reason', function () {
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
        ->assertJsonPath('episodes.0.error', 'Text overflows its box in zone [title].');
});
