<?php

use Spatie\Browsershot\Browsershot;

use function Pest\Laravel\get;

it('boots and serves the welcome page', function () {
    get('/')->assertSuccessful();
});

it('captures a png through headless chrome', function () {
    $path = storage_path('app/smoke.png');

    $browsershot = Browsershot::html('<div style="width:100px;height:50px;background:#FF9D5C"></div>')
        ->windowSize(100, 50);

    if ($nodeBinary = config('browsershot.node_binary')) {
        $browsershot->setNodeBinary($nodeBinary);
    }

    if ($npmBinary = config('browsershot.npm_binary')) {
        $browsershot->setNpmBinary($npmBinary);
    }

    $browsershot->setChromePath(config('browsershot.chrome_path'));

    if (config('browsershot.no_sandbox')) {
        $browsershot->noSandbox();
    }

    $browsershot->save($path);

    expect(file_exists($path))->toBeTrue();
    [$w, $h] = getimagesize($path);
    expect($w)->toBe(100)->and($h)->toBe(50);
});
