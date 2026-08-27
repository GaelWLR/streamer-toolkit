<?php

use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('backgrounds');
    Storage::fake('renders');
});

it('stores role values as arrays', function () {
    $series = Series::factory()->create([
        'color_roles' => ['primary' => 'rgb(43 41 143)', 'accent' => '#FF9D5C', 'outline' => '#000000', 'text' => '#FFFFFF'],
        'font_roles' => ['display' => 'anton', 'label' => 'anton'],
    ]);

    expect($series->fresh()->color_roles['accent'])->toBe('#FF9D5C')
        ->and($series->fresh()->font_roles['display'])->toBe('anton');
});

it('bumps its version on every save', function () {
    $series = Series::factory()->create();
    $before = $series->version;

    $series->update(['title' => 'BLUE PRINCE']);

    expect($series->fresh()->version)->toBe($before + 1);
});

it('scopes series to their owner', function () {
    $mine = Series::factory()->for($me = User::factory()->create())->create();
    Series::factory()->create();

    expect(Series::visibleTo($me)->pluck('id')->all())->toBe([$mine->id]);
});

it('cascades episodes from their series', function () {
    $series = Series::factory()->has(Episode::factory()->count(3))->create();

    expect($series->episodes)->toHaveCount(3);
});

it('guards user_id and version from mass assignment on series', function () {
    $series = new Series;
    $series->fill(['user_id' => 999, 'version' => 50, 'name' => 'Blue Prince']);

    expect($series->user_id)->toBeNull()
        ->and($series->version)->toBeNull()
        ->and($series->name)->toBe('Blue Prince');
});

it('guards version from mass assignment on episode', function () {
    $episode = new Episode;
    $episode->fill(['version' => 50, 'number' => '1']);

    expect($episode->version)->toBeNull()
        ->and($episode->number)->toBe('1');
});

it('prevents a user from viewing another users episode', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $episode = Episode::factory()->for(Series::factory()->for($owner))->create();

    expect($owner->can('view', $episode))->toBeTrue()
        ->and($stranger->can('view', $episode))->toBeFalse();
});

it('hands out episodes with their series and renders already loaded', function () {
    $series = Series::factory()->has(Episode::factory()->count(2))->create();

    $episodes = Series::findOrFail($series->id)->episodesWithContext();

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $episodes->each(function (Episode $episode) use ($series) {
        expect($episode->relationLoaded('renders'))->toBeTrue()
            ->and($episode->relationLoaded('series'))->toBeTrue()
            ->and($episode->series->is($series))->toBeTrue()
            ->and($episode->currentRender())->toBeNull();
    });

    expect($queries)->toBe(0);
});

it('deletes the background, its preview and every render file with the episode', function () {
    $series = Series::factory()->create();
    $episode = Episode::factory()->for($series)->create();
    $preview = $episode->background_path.'.preview.jpg';
    Storage::disk('backgrounds')->put($preview, 'PREVIEW');
    Storage::disk('renders')->put('out.png', 'PNGBYTES');
    Render::factory()->for($episode)->create(['status' => 'done', 'output_path' => 'out.png']);

    $backgroundPath = (string) $episode->background_path;
    $episode->delete();

    Storage::disk('backgrounds')->assertMissing($backgroundPath);
    Storage::disk('backgrounds')->assertMissing($preview);
    Storage::disk('renders')->assertMissing('out.png');
});

it('deletes every stored file with the series', function () {
    $series = Series::factory()->create();
    Storage::disk('backgrounds')->put($series->storageDirectory().'/bg.png', 'BACKGROUND');
    Storage::disk('renders')->put($series->storageDirectory().'/out.png', 'PNGBYTES');

    $directory = $series->storageDirectory();
    $series->delete();

    Storage::disk('backgrounds')->assertMissing($directory.'/bg.png');
    Storage::disk('renders')->assertMissing($directory.'/out.png');
});

it('keeps another series files when one series is deleted', function () {
    $kept = Series::factory()->create();
    $removed = Series::factory()->create();
    Storage::disk('renders')->put($kept->storageDirectory().'/out.png', 'PNGBYTES');

    $removed->delete();

    Storage::disk('renders')->assertExists($kept->storageDirectory().'/out.png');
});
