<?php

use App\Rendering\FontCatalog;
use Spatie\Browsershot\Browsershot;

function fitHtml(string $text, int $capHeight, ?int $maxWidth): string
{
    $face = FontCatalog::faceCss('anton');
    $max = $maxWidth ?? '';
    $view = view('thumbnails.partials.autofit')->render();

    return <<<HTML
    <!doctype html><meta charset="utf-8">
    <style>{$face} body{margin:0} #z{position:absolute;left:0;top:0;white-space:nowrap;line-height:1;font-family:'Anton'}</style>
    <div id="z" data-fit data-cap-height="{$capHeight}" data-cap-ratio="0.87" data-max-width="{$max}">{$text}</div>
    {$view}
    HTML;
}

function fitBrowsershot(string $html): Browsershot
{
    $browsershot = Browsershot::html($html);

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

    return $browsershot;
}

it('derives the font size from the cap height when width is not binding', function () {
    $size = fitBrowsershot(fitHtml('13', 115, null))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("document.getElementById('z').style.fontSize");

    expect((float) rtrim($size, 'px'))->toBeGreaterThan(131.0)->toBeLessThan(133.0);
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
