<?php

use App\Rendering\BrowsershotFactory;

use function Pest\Laravel\get;

it('boots and serves the welcome page', function () {
    get('/')->assertSuccessful();
});

it('captures a png through headless chrome', function () {
    $path = storage_path('app/smoke.png');

    BrowsershotFactory::make()
        ->setHtml('<div style="width:100px;height:50px;background:#FF9D5C"></div>')
        ->windowSize(100, 50)
        ->save($path);

    expect(file_exists($path))->toBeTrue();
    [$w, $h] = getimagesize($path);
    expect($w)->toBe(100)->and($h)->toBe(50);
});
