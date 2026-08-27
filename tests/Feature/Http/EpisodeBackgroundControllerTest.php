<?php

use App\Models\Episode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('serves the episode background image', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create();

    $this->actingAs($episode->series->user)
        ->get(route('episodes.background', $episode))
        ->assertOk();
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
