<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

function backgroundPixel(
    string $fixture,
    int $x,
    int $y,
    int $focalX,
    int $focalY,
    float $zoom,
    ?int $originX = null,
    ?int $originY = null,
): string {
    $source = base_path('tests/Fixtures/backgrounds/'.$fixture);
    [$sourceWidth, $sourceHeight] = getimagesize($source);

    $cover = max(1280 / $sourceWidth, 720 / $sourceHeight);
    $offsetX = -($focalX / 100) * ($sourceWidth * $cover - 1280);
    $offsetY = -($focalY / 100) * ($sourceHeight * $cover - 720);

    $originX ??= (int) round($focalX / 100 * 1280);
    $originY ??= (int) round($focalY / 100 * 720);

    $elementX = $originX + ($x - $originX) / $zoom;
    $elementY = $originY + ($y - $originY) / $zoom;

    return pixel(
        file_get_contents($source),
        (int) round(($elementX - $offsetX) / $cover),
        (int) round(($elementY - $offsetY) / $cover),
    );
}

function composite(string $foreground, float $alpha, string $background): string
{
    $mix = fn (int $offset) => (int) round(
        $alpha * hexdec(substr($foreground, $offset, 2)) + (1 - $alpha) * hexdec(substr($background, $offset, 2))
    );

    return sprintf('#%02X%02X%02X', $mix(1), $mix(3), $mix(5));
}

function pixel(string $png, int $x, int $y): string
{
    $image = imagecreatefromstring($png);
    $rgb = imagecolorat($image, $x, $y);

    return sprintf('#%02X%02X%02X', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
}

function expectPixelClose(string $actual, string $expected, int $tolerance = 1): void
{
    foreach ([1, 3, 5] as $offset) {
        expect(hexdec(substr($actual, $offset, 2)))
            ->toBeGreaterThanOrEqual(hexdec(substr($expected, $offset, 2)) - $tolerance)
            ->toBeLessThanOrEqual(hexdec(substr($expected, $offset, 2)) + $tolerance);
    }
}
