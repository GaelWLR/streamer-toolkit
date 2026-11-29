<?php

use App\Support\YoutubeVideoId;

it('accepts a bare identifier', function () {
    expect(YoutubeVideoId::parse('dQw4w9WgXcQ'))->toBe('dQw4w9WgXcQ');
});

it('accepts the published url shapes', function (string $input) {
    expect(YoutubeVideoId::parse($input))->toBe('dQw4w9WgXcQ');
})->with([
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s',
    'https://youtu.be/dQw4w9WgXcQ',
    'https://www.youtube.com/shorts/dQw4w9WgXcQ',
]);

it('trims surrounding whitespace', function () {
    expect(YoutubeVideoId::parse('  dQw4w9WgXcQ  '))->toBe('dQw4w9WgXcQ');
});

it('rejects anything it cannot recognise', function (string $input) {
    expect(YoutubeVideoId::parse($input))->toBeNull();
})->with([
    'https://vimeo.com/123456',
    'dQw4w9WgXc',
    'dQw4w9WgXcQQ',
    'https://www.youtube.com/watch?list=PL123',
    '',
]);
