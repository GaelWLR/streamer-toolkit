<?php

use App\Rendering\BrowsershotFactory;
use App\Rendering\FontCatalog;
use Spatie\Browsershot\Browsershot;

function fitHtml(string $text, int $capHeight, ?int $maxWidth, float $letterSpacing = 0.0): string
{
    $face = FontCatalog::faceCss('anton');
    $max = $maxWidth ?? '';
    $view = view('thumbnails.partials.autofit')->render();

    return <<<HTML
    <!doctype html><meta charset="utf-8">
    <style>{$face} body{margin:0} #z{position:absolute;left:0;top:0;white-space:nowrap;line-height:1;font-family:'Anton';letter-spacing:{$letterSpacing}px}</style>
    <div id="z" data-fit data-zone="title" data-cap-height="{$capHeight}" data-cap-ratio="0.87" data-max-width="{$max}" data-letter-spacing="{$letterSpacing}">{$text}</div>
    {$view}
    HTML;
}

function fitBrowsershot(string $html): Browsershot
{
    return BrowsershotFactory::make()->setHtml($html);
}

it('derives the font size from the cap height when width is not binding', function () {
    $size = fitBrowsershot(fitHtml('13', 115, null))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("document.getElementById('z').style.fontSize");

    expect((float) rtrim($size, 'px'))->toBeGreaterThan(131.0)->toBeLessThan(133.0);
});

it('pins the calibrated title size once letter spacing is applied', function () {
    $size = fitBrowsershot(fitHtml('MON JEU', 92, 480, 0.42))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("document.getElementById('z').style.fontSize");

    expect((float) rtrim($size, 'px'))->toBeGreaterThan(105.6)->toBeLessThan(105.8);
});

it('shrinks past the cap height when the text would overflow its box', function () {
    $size = fitBrowsershot(fitHtml('A VERY LONG SERIES TITLE INDEED', 92, 480))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("document.getElementById('z').style.fontSize");

    expect((float) rtrim($size, 'px'))->toBeLessThan(105.7);
});

it('keeps the fitted text inside the box', function () {
    $width = fitBrowsershot(fitHtml('A VERY LONG SERIES TITLE INDEED', 92, 480))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("document.getElementById('z').getBoundingClientRect().width");

    expect((float) $width)->toBeLessThanOrEqual(480.0);
});

it('converges on a box whose letter spacing dominates the measured width', function () {
    $status = fitBrowsershot(fitHtml('AAAAAAAAAAAAAAAAAAAA', 92, 480, 20.0))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("JSON.stringify({width: document.getElementById('z').getBoundingClientRect().width, overflow: window.__thumbFitOverflow})");

    $status = json_decode($status, true);

    expect($status['width'])->toBeLessThanOrEqual(480.0)
        ->and($status['overflow'])->toBe([]);
});
