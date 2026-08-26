<?php

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Rendering\SourceHash;
use App\Rendering\ThumbnailRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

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

it('marks a render stale once its sources move on', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $render = Render::factory()->for($episode)->create(['source_hash' => SourceHash::for($episode)]);

    expect($render->isStale())->toBeFalse();

    $episode->update(['number' => '14']);

    expect($render->fresh()->isStale())->toBeTrue();
});

it('writes a png to the disk and marks the render done', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->for(Series::factory())->create();

    (new RenderThumbnail($episode))->handle(app(ThumbnailRenderer::class));

    $render = Render::where('episode_id', $episode->id)->sole();
    expect($render->status)->toBe('done')
        ->and(Storage::disk('renders')->exists($render->output_path))->toBeTrue();
});

it('queues one job per episode in a batch', function () {
    Bus::fake();
    $series = Series::factory()->has(Episode::factory()->count(4))->create();

    $series->episodes->each(fn (Episode $e) => RenderThumbnail::dispatch($e));

    Bus::assertDispatchedTimes(RenderThumbnail::class, 4);
});
