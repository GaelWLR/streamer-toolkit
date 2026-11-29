<?php

use App\Models\Episode;
use App\Models\User;
use App\Support\BackgroundPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('serves a downscaled preview instead of the full-size original', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create();

    $response = $this->actingAs($episode->series->user)
        ->get(route('episodes.background', $episode))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    [$originalWidth, $originalHeight] = getimagesizefromstring(
        (string) Storage::disk('backgrounds')->get((string) $episode->background_path)
    );
    [$width, $height] = getimagesizefromstring($response->streamedContent());

    expect([$originalWidth, $originalHeight])->toBe([640, 1280])
        ->and([$width, $height])->toBe([224, 448]);
});

it('caches the preview beside the original instead of re-encoding on every request', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create();

    $this->actingAs($episode->series->user)
        ->get(route('episodes.background', $episode))
        ->assertOk();

    Storage::disk('backgrounds')->assertExists(BackgroundPreview::pathFor($episode));
});

it('returns 404 when the episode has no background', function () {
    $episode = Episode::factory()->withoutBackground()->create();

    $this->actingAs($episode->series->user)
        ->get(route('episodes.background', $episode))
        ->assertNotFound();
});

it('forbids viewing another user episode background', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('episodes.background', $episode))
        ->assertForbidden();
});

it('refuses an unauthenticated request for a background', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create();

    $this->get(route('episodes.background', $episode))->assertRedirect(route('login'));
});
