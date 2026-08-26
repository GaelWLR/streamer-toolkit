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

    // The rendered HTML is written to a temp file shared with the "chrome"
    // container (see config/browsershot.php) so the remote browser can
    // reach it via the same file:// path.
    $browsershot->setCustomTempPath(config('browsershot.temp_path'));

    // Chrome for Testing has no genuine Linux arm64 build, so the Sail image
    // does not run its own browser. Instead, connect to the "chrome" sidecar
    // container over its DevTools protocol port. Its DevTools HTTP endpoint
    // rejects a non-IP Host header, so the configured hostname is resolved
    // to an IP address first.
    $chromeHost = config('browsershot.chrome.host');
    $chromePort = config('browsershot.chrome.port');
    $chromeIp = gethostbyname($chromeHost);

    expect($chromeIp)->not->toBe($chromeHost, "Could not resolve Chrome host [{$chromeHost}] to an IP address.");

    $browsershot->setRemoteInstance($chromeIp, $chromePort);

    $browsershot->save($path);

    expect(file_exists($path))->toBeTrue();
    [$w, $h] = getimagesize($path);
    expect($w)->toBe(100)->and($h)->toBe(50);
});
