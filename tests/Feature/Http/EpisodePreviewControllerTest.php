<?php

use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('serves the layout html for the owner', function () {
    $series = Series::factory()->create(['title' => 'BLUE PRINCE']);
    $episode = Episode::factory()->for($series)->create(['number' => '13', 'focal_x' => 40, 'focal_y' => 60]);

    $response = $this->actingAs($series->user)->get(route('episodes.preview', $episode));

    $response->assertOk();
    expect($response->getContent())
        ->toContain('--focal-x: 40%')
        ->toContain('--focal-y: 60%')
        ->toContain('BLUE PRINCE');
});

it('serves an episode that has no background yet', function () {
    $episode = Episode::factory()->withoutBackground()->create();

    $this->actingAs($episode->series->user)
        ->get(route('episodes.preview', $episode))
        ->assertOk();
});

it('explains a vanished background instead of failing, and still publishes metrics', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create(['background_path' => 'series/1/gone.jpg']);

    $response = $this->actingAs($episode->series->user)
        ->get(route('episodes.preview', $episode));

    $response->assertOk();
    expect($response->getContent())
        ->toContain('L’image de fond de cet épisode est introuvable.')
        ->toContain("type: 'framing-metrics'")
        ->toContain('naturalWidth: 0')
        ->toContain('canvasWidth: 1280');
});

it('refuses another user', function () {
    $episode = Episode::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('episodes.preview', $episode))
        ->assertForbidden();
});

it('refuses a guest', function () {
    $episode = Episode::factory()->create();

    $this->get(route('episodes.preview', $episode))->assertRedirect(route('login'));
});
