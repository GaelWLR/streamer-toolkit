<?php

use App\Models\Episode;
use App\Models\Series;
use App\Rendering\ThumbnailRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function pixel(string $png, int $x, int $y): string
{
    $im = imagecreatefromstring($png);
    $rgb = imagecolorat($im, $x, $y);

    return sprintf('#%02X%02X%02X', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
}

beforeEach(function () {
    $this->episode = Episode::factory()->for(
        Series::factory()->create([
            'title' => 'BLUE PRINCE',
            'layout_slug' => 'diagonal',
            'color_roles' => ['primary' => 'rgb(43 41 143)', 'accent' => '#FF9D5C', 'outline' => '#000000', 'text' => '#FFFFFF'],
            'font_roles' => ['display' => 'anton', 'label' => 'anton'],
        ])
    )->create(['number' => '13']);
});

it('renders at the layout canvas size', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    [$w, $h] = getimagesizefromstring($png);
    expect($w)->toBe(1280)->and($h)->toBe(720);
});

it('paints the frame in the accent role', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    expect(pixel($png, 2, 360))->toBe('#FF9D5C')
        ->and(pixel($png, 640, 2))->toBe('#FF9D5C');
});

it('paints the diagonal surfaces on the correct side of the edge', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    // x = 769.7 - 1.5254*y ; at y=400 the edge sits at x≈159
    expect(pixel($png, 140, 400))->not->toBe(pixel($png, 180, 400));
});

it('falls back to a default when the series omits a role the layout needs', function () {
    $this->episode->series->update(['color_roles' => ['accent' => '#FF9D5C']]);

    $png = app(ThumbnailRenderer::class)->render($this->episode);

    expect(getimagesizefromstring($png)[0])->toBe(1280);
});

it('reports no missing font for a family the catalog embeds', function () {
    expect(app(ThumbnailRenderer::class)->missingFonts($this->episode))->toBe([]);
});
