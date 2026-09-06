<?php

use App\Models\Episode;
use App\Models\Series;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('bumps the series version when a painted attribute changes', function () {
    $series = Series::factory()->create(['version' => 1]);

    $series->update(['title' => 'NOUVEAU TITRE']);

    expect($series->fresh()->version)->toBe(2);
});

it('leaves the series version alone when only its admin name changes', function () {
    $series = Series::factory()->create(['version' => 1]);

    $series->update(['name' => 'Un autre nom']);

    expect($series->fresh()->version)->toBe(1);
});

it('bumps the episode version when its framing changes', function () {
    $episode = Episode::factory()->create(['version' => 1]);

    $episode->update(['focal_x' => 70]);

    expect($episode->fresh()->version)->toBe(2);
});

it('does not bump a version when the update changes nothing', function () {
    $series = Series::factory()->create(['version' => 1, 'title' => 'MEME TITRE']);

    $series->update(['title' => 'MEME TITRE']);

    expect($series->fresh()->version)->toBe(1);
});
