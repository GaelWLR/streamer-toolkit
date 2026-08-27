<?php

use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('downloads one rendered thumbnail', function () {
    Storage::fake('renders');
    $render = Render::factory()->create(['status' => 'done', 'output_path' => 'a.png']);
    Storage::disk('renders')->put('a.png', 'PNGBYTES');

    $this->actingAs($render->episode->series->user)
        ->get(route('renders.download', $render))
        ->assertOk()
        ->assertDownload();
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

it('refuses to zip a series with no downloadable render', function () {
    $series = Series::factory()->has(Episode::factory()->count(2))->create();

    $this->actingAs($series->user)
        ->get(route('series.renders.download', $series))
        ->assertNotFound();
});

it('zips only the latest render of an episode, skipping superseded ones', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->create();
    Storage::disk('renders')->put('old.png', 'OLD');
    Storage::disk('renders')->put('new.png', 'NEW');
    Render::factory()->for($episode)->create(['source_hash' => str_repeat('1', 32), 'status' => 'done', 'output_path' => 'old.png']);
    Render::factory()->for($episode)->create(['source_hash' => str_repeat('2', 32), 'status' => 'done', 'output_path' => 'new.png']);

    $response = $this->actingAs($episode->series->user)
        ->get(route('series.renders.download', $episode->series))
        ->assertOk();

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());

    expect($zip->numFiles)->toBe(1)
        ->and($zip->getFromName("episode-{$episode->number}.png"))->toBe('NEW');

    $zip->close();
});

it('zips every current render of a series', function () {
    Storage::fake('renders');
    $series = Series::factory()->has(Episode::factory()->count(2))->create();
    $series->episodes->each(function (Episode $episode) {
        $path = "e{$episode->id}.png";
        Storage::disk('renders')->put($path, 'PNGBYTES');
        Render::factory()->for($episode)->create(['status' => 'done', 'output_path' => $path]);
    });

    $this->actingAs($series->user)
        ->get(route('series.renders.download', $series))
        ->assertOk()
        ->assertHeader('content-type', 'application/zip');
});
