<?php

use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('lists only the signed-in user series', function () {
    $me = User::factory()->create();
    $mine = Series::factory()->for($me)->create(['name' => 'Blue Prince']);
    Series::factory()->create(['name' => 'Someone else']);

    $this->actingAs($me)->get(route('series.index'))
        ->assertInertia(fn ($page) => $page
            ->component('series/Index')
            ->has('series', 1)
            ->where('series.0.name', 'Blue Prince'));
});

it('offers the roles declared by the chosen layout', function () {
    $me = User::factory()->create();

    $this->actingAs($me)->get(route('series.create'))
        ->assertInertia(fn ($page) => $page
            ->has('layouts.0.colorRoles', 4)
            ->has('layouts.0.fontRoles', 2)
            ->has('fonts'));
});

it('stores a series owned by the signed-in user', function () {
    $me = User::factory()->create();

    $this->actingAs($me)->post(route('series.store'), [
        'name' => 'Blue Prince',
        'title' => 'BLUE PRINCE',
        'layout_slug' => 'diagonal',
        'color_roles' => ['primary' => 'rgb(43 41 143)', 'accent' => '#FF9D5C', 'outline' => '#000000', 'text' => '#FFFFFF'],
        'font_roles' => ['display' => 'anton', 'label' => 'anton'],
    ])->assertRedirect();

    expect(Series::sole()->user_id)->toBe($me->id);
});

it('rejects a layout slug the registry does not know', function () {
    $me = User::factory()->create();

    $this->actingAs($me)->post(route('series.store'), [
        'name' => 'Nope',
        'title' => 'NOPE',
        'layout_slug' => 'does-not-exist',
        'color_roles' => [],
        'font_roles' => [],
    ])->assertSessionHasErrors('layout_slug');
});

it('forbids editing another user series', function () {
    $series = Series::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('series.edit', $series))
        ->assertForbidden();
});

it('lists episodes in numeric order past nine', function () {
    Storage::fake('backgrounds');
    $me = User::factory()->create();
    $series = Series::factory()->for($me)->create();
    Episode::factory()->for($series)->create(['number' => '10']);
    Episode::factory()->for($series)->create(['number' => '2']);
    Episode::factory()->for($series)->create(['number' => '1']);

    $this->actingAs($me)->get(route('series.show', $series))
        ->assertInertia(fn ($page) => $page
            ->component('series/Show')
            ->where('episodes.0.number', '1')
            ->where('episodes.1.number', '2')
            ->where('episodes.2.number', '10'));
});

it('serves the episode background over the authenticated route instead of inlining it', function () {
    Storage::fake('backgrounds');
    $me = User::factory()->create();
    $series = Series::factory()->for($me)->create();
    $episode = Episode::factory()->for($series)->create();

    $response = $this->actingAs($me)->get(route('series.show', $series));
    $page = json_decode(json_encode($response->viewData('page')), true);
    $backgroundUrl = $page['props']['episodes'][0]['background_url'];

    expect($backgroundUrl)->toBe(route('episodes.background', $episode));

    $this->get($backgroundUrl)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');
});
