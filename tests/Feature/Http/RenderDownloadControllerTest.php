<?php

use App\Models\Render;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('downloads one rendered thumbnail', function () {
    Storage::fake('renders');
    $render = Render::factory()->create(['status' => 'done', 'output_path' => 'a.png']);
    Storage::disk('renders')->put('a.png', 'PNGBYTES');

    $response = $this->actingAs($render->episode->series->user)
        ->get(route('renders.download', $render))
        ->assertOk()
        ->assertDownload("episode-{$render->episode->number}.png");

    expect($response->streamedContent())->toBe('PNGBYTES');
});

it('refuses to download a done render whose file has vanished from the disk', function () {
    Storage::fake('renders');
    $render = Render::factory()->create(['status' => 'done', 'output_path' => 'gone.png']);

    $this->actingAs($render->episode->series->user)
        ->get(route('renders.download', $render))
        ->assertNotFound();
});

it('refuses to download a render that never succeeded', function () {
    $render = Render::factory()->create(['status' => 'failed', 'output_path' => null]);

    $this->actingAs($render->episode->series->user)
        ->get(route('renders.download', $render))
        ->assertNotFound();
});

it('forbids downloading another user render', function () {
    Storage::fake('renders');
    $render = Render::factory()->create(['status' => 'done', 'output_path' => 'a.png']);
    Storage::disk('renders')->put('a.png', 'PNGBYTES');

    $this->actingAs(User::factory()->create())
        ->get(route('renders.download', $render))
        ->assertForbidden();
});
