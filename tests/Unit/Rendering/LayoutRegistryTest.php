<?php

use App\Rendering\LayoutRegistry;
use App\Rendering\RenderContext;

it('resolves the diagonal layout at youtube thumbnail size', function () {
    $layout = LayoutRegistry::default()->get('diagonal');

    expect($layout->slug)->toBe('diagonal')
        ->and($layout->version)->toBe(1)
        ->and($layout->width)->toBe(1280)
        ->and($layout->height)->toBe(720);
});

it('declares the roles it consumes', function () {
    $layout = LayoutRegistry::default()->get('diagonal');

    expect($layout->colorRoles)->toEqualCanonicalizing(['primary', 'accent', 'outline', 'text'])
        ->and($layout->fontRoles)->toEqualCanonicalizing(['display', 'label']);
});

it('declares the view dependencies its render actually depends on', function () {
    $layout = LayoutRegistry::default()->get('diagonal');

    expect($layout->viewDependencies)->toContain('thumbnails.partials.autofit')
        ->and($layout->viewDependencies)->toContain(RenderContext::EPISODE_LABEL);
});

it('places the title box by cap height rather than font size', function () {
    $title = LayoutRegistry::default()->get('diagonal')->textBoxes['title'];

    expect($title->field)->toBe('title')
        ->and($title->fontRole)->toBe('display')
        ->and($title->colorRole)->toBe('accent')
        ->and($title->x)->toBe(27)
        ->and($title->y)->toBe(32)
        ->and($title->capHeight)->toBe(92)
        ->and($title->maxWidth)->toBe(480)
        ->and($title->letterSpacing)->toBe(0.42);
});

it('rejects an unknown layout', function () {
    LayoutRegistry::default()->get('nope');
})->throws(InvalidArgumentException::class);
