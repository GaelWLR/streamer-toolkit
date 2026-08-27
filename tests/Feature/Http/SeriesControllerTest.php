<?php

use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
