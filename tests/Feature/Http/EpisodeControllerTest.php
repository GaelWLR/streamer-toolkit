<?php

use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use App\Rendering\RenderContext;
use App\Support\BackgroundPreview;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('creates one episode per uploaded image, numbered in filename order', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $this->actingAs($series->user)->post(route('episodes.upload', $series), [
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

    $this->actingAs($series->user)->post(route('episodes.upload', $series), [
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

    $this->actingAs($series->user)->post(route('episodes.upload', $series), [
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
        $this->actingAs($series->user)->post(route('episodes.upload', $series), [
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
        $this->actingAs($series->user)->post(route('episodes.upload', $series), [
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

    $this->actingAs($series->user)->post(route('episodes.upload', $series), [
        'backgrounds' => [UploadedFile::fake()->image('bg.jpg', 1920, 1080)],
    ]);

    Storage::disk('backgrounds')->assertExists($series->episodes()->sole()->background_path);
});

it('rejects a non-image upload', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $this->actingAs($series->user)->post(route('episodes.upload', $series), [
        'backgrounds' => [UploadedFile::fake()->create('notes.pdf', 100)],
    ])->assertSessionHasErrors('backgrounds.0');
});

it('forbids uploading into another user series', function () {
    Storage::fake('backgrounds');
    $series = Series::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('episodes.upload', $series), [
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

it('creates one empty episode numbered after the last one', function () {
    $series = Series::factory()->create();
    Episode::factory()->for($series)->create(['number' => '12']);

    $this->actingAs($series->user)
        ->post(route('episodes.store', $series))
        ->assertRedirect();

    $episode = $series->episodes()->orderByDesc('id')->first();

    expect($episode->number)->toBe('13')
        ->and($episode->background_path)->toBeNull();
});

it('refuses to create an episode in another user series', function () {
    $series = Series::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('episodes.store', $series))
        ->assertForbidden();

    expect($series->episodes()->count())->toBe(0);
});

it('refuses to open another user episode form', function () {
    $episode = Episode::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('episodes.edit', $episode))
        ->assertForbidden();
});

it('updates an episode without touching its render version for metadata alone', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create(['version' => 1]);

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => $episode->focal_x,
        'focal_y' => $episode->focal_y,
        'zoom' => $episode->zoom,
        'video_title' => 'Un titre',
        'youtube_video_id' => 'https://youtu.be/dQw4w9WgXcQ',
    ])->assertRedirect();

    $episode->refresh();

    expect($episode->video_title)->toBe('Un titre')
        ->and($episode->youtube_video_id)->toBe('dQw4w9WgXcQ')
        ->and($episode->version)->toBe(1);
});

it('bumps the version when the framing changes', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create(['version' => 1, 'focal_x' => 50]);

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 25,
        'focal_y' => $episode->focal_y,
        'zoom' => $episode->zoom,
    ]);

    expect($episode->fresh()->version)->toBe(2);
});

it('replaces the background image, taking the old file and its preview with it', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create(['version' => 1]);

    $previous = $episode->background_path;
    $previousPreview = app(BackgroundPreview::class)->generate($episode);

    Storage::disk('backgrounds')->assertExists([$previous, $previousPreview]);

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 1.0,
        'background' => UploadedFile::fake()->image('new.jpg', 1920, 1080),
    ])->assertRedirect();

    $episode->refresh();

    expect($episode->background_path)->not->toBe($previous)
        ->and($episode->background_path)->toStartWith($episode->series->storageDirectory().'/')
        ->and($episode->version)->toBe(2);

    Storage::disk('backgrounds')->assertExists($episode->background_path);
    Storage::disk('backgrounds')->assertMissing([$previous, $previousPreview]);
});

it('rejects a number already taken in the same series', function () {
    $series = Series::factory()->create();
    Episode::factory()->for($series)->create(['number' => '13']);
    $episode = Episode::factory()->for($series)->create(['number' => '14']);

    $this->actingAs($series->user)->patch(route('episodes.update', $episode), [
        'number' => '13',
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 1.0,
    ])->assertSessionHasErrors('number');

    expect($episode->fresh()->number)->toBe('14');
});

it('rejects an unparseable video link', function () {
    $episode = Episode::factory()->create();

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 1.0,
        'youtube_video_id' => 'https://vimeo.com/123',
    ])->assertSessionHasErrors('youtube_video_id');
});

it('keeps the fit signature stable when only the episode number changes', function () {
    $series = Series::factory()->create();
    $first = Episode::factory()->for($series)->create(['number' => '1']);
    $second = Episode::factory()->for($series)->create(['number' => '148']);

    // The number's zone declares no max width, so it cannot overflow and must
    // not enter the signature. Editable numbers must not break that.
    expect(RenderContext::for($first)->fitSignature())
        ->toBe(RenderContext::for($second)->fitSignature());
});

it('rejects a zoom above its upper bound', function () {
    $episode = Episode::factory()->create();

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 4.5,
    ])->assertSessionHasErrors('zoom');
});

it('rejects a zoom below its lower bound', function () {
    $episode = Episode::factory()->create();

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 0.5,
    ])->assertSessionHasErrors('zoom');
});

it('refuses to update another user episode', function () {
    $episode = Episode::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('episodes.update', $episode), [
            'number' => '99',
            'focal_x' => 50,
            'focal_y' => 50,
            'zoom' => 1.0,
        ])->assertForbidden();
});

it('refuses a stranger before validation can report on the series numbering', function () {
    $series = Series::factory()->create();
    Episode::factory()->for($series)->create(['number' => '13']);
    $episode = Episode::factory()->for($series)->create(['number' => '14']);

    $this->actingAs(User::factory()->create())
        ->patch(route('episodes.update', $episode), [
            'number' => '13',
            'focal_x' => 50,
            'focal_y' => 50,
            'zoom' => 1.0,
        ])->assertForbidden()->assertSessionHasNoErrors();
});
