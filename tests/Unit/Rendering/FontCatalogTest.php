<?php

use App\Rendering\FontCatalog;
use Tests\TestCase;

uses(TestCase::class);

it('exposes anton with its cap height ratio', function () {
    $anton = FontCatalog::get('anton');

    expect($anton['name'])->toBe('Anton')
        ->and($anton['capHeightRatio'])->toBe(0.87);
});

it('embeds the font as a data uri', function () {
    expect(FontCatalog::dataUri('anton'))->toStartWith('data:font/ttf;base64,');
});

it('builds a font-face rule that carries the payload inline', function () {
    $css = FontCatalog::faceCss('anton');

    expect($css)->toContain("font-family: 'Anton'")
        ->and($css)->toContain('data:font/ttf;base64,')
        ->and($css)->not->toContain('http');
});

it('rejects an unknown family', function () {
    FontCatalog::get('comic-sans');
})->throws(InvalidArgumentException::class);
