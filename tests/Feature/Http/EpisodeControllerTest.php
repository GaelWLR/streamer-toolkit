<?php

use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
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
            UploadedFile::fake()->image('ep-01.jpg', 1920, 1080),
        ],
    ])->assertRedirect();

    expect($series->episodes()->orderBy('number')->pluck('number')->all())->toBe(['1', '2']);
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
