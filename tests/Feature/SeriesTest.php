<?php

use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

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
