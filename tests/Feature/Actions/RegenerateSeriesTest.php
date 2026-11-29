<?php

use App\Actions\RegenerateSeries;
use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Rendering\LayoutManifest;
use App\Rendering\LayoutRegistry;
use App\Rendering\SourceHash;
use Illuminate\Database\UniqueConstraintViolationException;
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
    // Outside EpisodeFactory's 1-999 range so this can never collide with a
    // sibling episode's factory-generated number under the (series_id,
    // number) unique index — that collision is real, not theoretical: it
    // fired intermittently under --parallel when this used '99'.
    $moved->update(['number' => '9999']);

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

it('persists a pending render row synchronously so status is not missing before a worker runs', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();

    app(RegenerateSeries::class)->handle($series);

    $render = Render::where('episode_id', $episode->id)->sole();
    expect($render->status)->toBe('pending')
        ->and($render->source_hash)->toBe(SourceHash::for($episode->fresh()));
});

it('does not re-queue an episode whose render is already pending at the current hash', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode), 'status' => 'pending',
    ]);

    expect(app(RegenerateSeries::class)->handle($series))->toBe(0);
    Queue::assertNothingPushed();
});

it('dispatches the specific episode whose render is stale, not just some episode', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory()->count(3))->create();
    $series->episodes->each(fn (Episode $e) => Render::factory()->for($e)->create([
        'source_hash' => SourceHash::for($e), 'status' => 'done', 'output_path' => 'x.png',
    ]));

    $moved = $series->episodes->first();
    // Outside EpisodeFactory's 1-999 range so this can never collide with a
    // sibling episode's factory-generated number under the (series_id,
    // number) unique index — that collision is real, not theoretical: it
    // fired intermittently under --parallel when this used '99'.
    $moved->update(['number' => '9999']);

    app(RegenerateSeries::class)->handle($series->fresh());

    Queue::assertPushed(RenderThumbnail::class, fn (RenderThumbnail $job) => $job->episode->is($moved));
});

it('treats a concurrent writer marking the same episode pending as success, not a 500', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();

    $event = 'eloquent.saving: '.Render::class;

    Render::getEventDispatcher()->listen($event, function (Render $render) use ($episode) {
        if ($render->exists || $render->episode_id !== $episode->id) {
            return null;
        }

        throw new UniqueConstraintViolationException(
            'sqlite',
            'insert into "renders" ...',
            [],
            new PDOException('UNIQUE constraint failed: renders.episode_id, renders.source_hash')
        );
    });

    try {
        expect(fn () => app(RegenerateSeries::class)->handle($series))->not->toThrow(UniqueConstraintViolationException::class);
    } finally {
        Render::getEventDispatcher()->forget($event);
    }

    Queue::assertPushed(RenderThumbnail::class, 1);
});

it('re-queues an episode whose render has been pending past the timeout', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'pending',
        'updated_at' => now()->subMinutes(Render::PENDING_TIMEOUT_MINUTES + 1),
    ]);

    expect(app(RegenerateSeries::class)->handle($series))->toBe(1);
    Queue::assertPushed(RenderThumbnail::class, 1);
});

it('restarts the timeout clock when it re-queues a stalled render', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    $render = Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'pending',
        'updated_at' => now()->subMinutes(Render::PENDING_TIMEOUT_MINUTES + 1),
    ]);

    app(RegenerateSeries::class)->handle($series);

    expect($render->fresh()->updated_at?->gt(now()->subMinute()))->toBeTrue()
        ->and($render->fresh()->hasStalled())->toBeFalse();
});

it('re-queues an episode whose done render file has vanished from the disk', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'done',
        'output_path' => 'gone.png',
    ]);

    expect(app(RegenerateSeries::class)->handle($series))->toBe(1);
    Queue::assertPushed(RenderThumbnail::class, 1);
});

it('keeps a downloadable render available while a forced re-render is queued', function () {
    Queue::fake();
    $series = Series::factory()->has(Episode::factory())->create();
    $episode = $series->episodes->sole();
    $render = Render::factory()->for($episode)->create([
        'source_hash' => SourceHash::for($episode),
        'status' => 'done',
        'output_path' => 'x.png',
    ]);

    expect(app(RegenerateSeries::class)->handle($series, force: true))->toBe(1);
    Queue::assertPushed(RenderThumbnail::class, 1);

    expect($render->fresh()->status)->toBe('done')
        ->and($render->fresh()->output_path)->toBe('x.png')
        ->and($render->fresh()->isDownloadable())->toBeTrue();
});
