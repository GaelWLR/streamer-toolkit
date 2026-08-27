<?php

use App\Rendering\BrowsershotFactory;
use Illuminate\Support\Facades\Route;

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

it('registers no auto-served route for the local disk', function () {
    // `serve => true` publishes an unauthenticated route over the whole disk.
    // Nothing tenant-owned lives on `local` today, but that same auto-registered
    // route opened the tenancy hole twice on this branch.
    expect(Route::has('storage.local'))->toBeFalse();
});
