<?php

use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('creates one episode per uploaded image, numbered in filename order', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $this->actingAs($series->user)->post(route('series.episodes.store', $series), [
        'backgrounds' => [
            UploadedFile::fake()->image('ep-02.jpg', 1920, 1080),
            UploadedFile::fake()->image('ep-01.jpg', 1280, 720),
        ],
    ])->assertRedirect();

    $episodes = $series->episodes()->orderBy('id')->get();
    expect($episodes->pluck('number')->all())->toBe(['1', '2']);

    [$firstWidth, $firstHeight] = getimagesizefromstring(
        (string) Storage::disk('backgrounds')->get($episodes[0]->background_path)
    );
    [$secondWidth, $secondHeight] = getimagesizefromstring(
        (string) Storage::disk('backgrounds')->get($episodes[1]->background_path)
    );

    expect([$firstWidth, $firstHeight])->toBe([1280, 720])
        ->and([$secondWidth, $secondHeight])->toBe([1920, 1080]);
});

it('continues numbering after the existing episodes', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();
    Episode::factory()->for($series)->create(['number' => '7']);

    $this->actingAs($series->user)->post(route('series.episodes.store', $series), [
        'backgrounds' => [UploadedFile::fake()->image('next.jpg', 1920, 1080)],
    ]);

    expect($series->episodes()->orderByDesc('id')->first()->number)->toBe('8');
});

it('continues numbering numerically once the series has ten or more episodes', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    foreach (range(1, 10) as $number) {
        Episode::factory()->for($series)->create(['number' => (string) $number]);
    }

    $this->actingAs($series->user)->post(route('series.episodes.store', $series), [
        'backgrounds' => [UploadedFile::fake()->image('next.jpg', 1920, 1080)],
    ])->assertRedirect();

    expect($series->episodes()->orderByRaw('CAST(number AS INTEGER)')->pluck('number')->all())
        ->toBe(['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11']);
});

it('retries once a unique-index collision fires instead of surfacing it to the caller', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $remainingFailures = 1;
    $event = 'eloquent.saving: '.Episode::class;

    Episode::getEventDispatcher()->listen($event, function (Episode $episode) use ($series, &$remainingFailures) {
        if ($episode->exists || $episode->series_id !== $series->id || $remainingFailures <= 0) {
            return null;
        }

        $remainingFailures--;

        throw new UniqueConstraintViolationException(
            'sqlite',
            'insert into "episodes" ...',
            [],
            new PDOException('UNIQUE constraint failed: episodes.series_id, episodes.number')
        );
    });

    try {
        $this->actingAs($series->user)->post(route('series.episodes.store', $series), [
            'backgrounds' => [UploadedFile::fake()->image('racing.jpg', 1920, 1080)],
        ])->assertRedirect()->assertSessionHasNoErrors();
    } finally {
        Episode::getEventDispatcher()->forget($event);
    }

    expect($remainingFailures)->toBe(0)
        ->and($series->episodes()->pluck('number')->all())->toBe(['1']);
});

it('gives up gracefully once the collision keeps happening on every attempt', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $event = 'eloquent.saving: '.Episode::class;

    Episode::getEventDispatcher()->listen($event, function (Episode $episode) use ($series) {
        if ($episode->exists || $episode->series_id !== $series->id) {
            return null;
        }

        throw new UniqueConstraintViolationException(
            'sqlite',
            'insert into "episodes" ...',
            [],
            new PDOException('UNIQUE constraint failed: episodes.series_id, episodes.number')
        );
    });

    try {
        $this->actingAs($series->user)->post(route('series.episodes.store', $series), [
            'backgrounds' => [UploadedFile::fake()->image('racing.jpg', 1920, 1080)],
        ])->assertRedirect()->assertSessionHasErrors('backgrounds');
    } finally {
        Episode::getEventDispatcher()->forget($event);
    }

    expect($series->episodes()->count())->toBe(0);
});

it('stores the background on the backgrounds disk', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $this->actingAs($series->user)->post(route('series.episodes.store', $series), [
        'backgrounds' => [UploadedFile::fake()->image('bg.jpg', 1920, 1080)],
    ]);

    Storage::disk('backgrounds')->assertExists($series->episodes()->sole()->background_path);
});

it('rejects a non-image upload', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $this->actingAs($series->user)->post(route('series.episodes.store', $series), [
        'backgrounds' => [UploadedFile::fake()->create('notes.pdf', 100)],
    ])->assertSessionHasErrors('backgrounds.0');
});

it('forbids uploading into another user series', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('series.episodes.store', $series), [
            'backgrounds' => [UploadedFile::fake()->image('bg.jpg')],
        ])->assertForbidden();
});

it('deletes an episode owned by the signed-in user', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();
    $episode = Episode::factory()->for($series)->create();

    $this->actingAs($series->user)->delete(route('episodes.destroy', $episode))
        ->assertRedirect();

    expect(Episode::find($episode->id))->toBeNull();
});

it('forbids deleting another user episode', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('episodes.destroy', $episode))
        ->assertForbidden();
});
