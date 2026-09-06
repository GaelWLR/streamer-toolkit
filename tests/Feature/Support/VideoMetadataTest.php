<?php

use App\Models\Episode;
use App\Models\Series;
use App\Support\VideoMetadata;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('interpolates the series template with the episode number', function () {
    $series = Series::factory()->create(['video_title_template' => 'Blue Prince — Épisode {{ number }}']);
    $episode = Episode::factory()->for($series)->create(['number' => '13', 'video_title' => null]);

    expect(VideoMetadata::title($episode))->toBe('Blue Prince — Épisode 13');
});

it('takes an episode override verbatim, without interpolating it', function () {
    $series = Series::factory()->create(['video_title_template' => 'Épisode {{ number }}']);
    $episode = Episode::factory()->for($series)->create([
        'number' => '13',
        'video_title' => 'Le donjon secret {{ number }}',
    ]);

    expect(VideoMetadata::title($episode))->toBe('Le donjon secret {{ number }}');
});

it('falls back to the series template once the episode override is emptied', function () {
    $series = Series::factory()->create(['video_title_template' => 'Blue Prince — Épisode {{ number }}']);
    $episode = Episode::factory()->for($series)->create(['number' => '13', 'video_title' => '']);

    expect(VideoMetadata::title($episode))->toBe('Blue Prince — Épisode 13');
});

it('returns null when neither the series nor the episode says anything', function () {
    $series = Series::factory()->create(['video_title_template' => null]);
    $episode = Episode::factory()->for($series)->create(['video_title' => null]);

    expect(VideoMetadata::title($episode))->toBeNull();
});

it('tolerates spacing inside the delimiters', function () {
    $series = Series::factory()->create(['video_description_template' => "Épisode {{number}}.\nÉpisode {{  number  }}."]);
    $episode = Episode::factory()->for($series)->create(['number' => '7', 'video_description' => null]);

    expect(VideoMetadata::description($episode))->toBe("Épisode 7.\nÉpisode 7.");
});

it('lists the variables a template names that do not exist', function () {
    expect(VideoMetadata::unknownVariables('{{ number }} de {{ saison }} et {{ number }}'))
        ->toBe(['saison']);
});

it('lists nothing for a template with no variables at all', function () {
    expect(VideoMetadata::unknownVariables('Un titre fixe'))->toBe([]);
});

it('lists nothing for an absent template', function () {
    expect(VideoMetadata::unknownVariables(null))->toBe([]);
});

it('reports a placeholder that is not a valid variable name at all', function () {
    expect(VideoMetadata::unknownVariables('{{ 1number }} et {{ number-2 }} mais pas {{ number }}'))
        ->toBe(['{{ 1number }}', '{{ number-2 }}']);
});
