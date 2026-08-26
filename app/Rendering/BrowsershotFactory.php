<?php

namespace App\Rendering;

use Spatie\Browsershot\Browsershot;

class BrowsershotFactory
{
    public static function make(): Browsershot
    {
        $browsershot = new Browsershot;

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
}
