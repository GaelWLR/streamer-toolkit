<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Node Binary Path
    |--------------------------------------------------------------------------
    |
    | Absolute path to the Node.js binary Browsershot should use to run its
    | headless Chrome bridge. Leave null to let Browsershot resolve "node"
    | from the system PATH (the Sail image ships Node on PATH already).
    |
    */

    'node_binary' => env('BROWSERSHOT_NODE_BINARY'),

    /*
    |--------------------------------------------------------------------------
    | NPM Binary Path
    |--------------------------------------------------------------------------
    |
    | Absolute path to the npm binary. Leave null to let Browsershot resolve
    | "npm" from the system PATH.
    |
    */

    'npm_binary' => env('BROWSERSHOT_NPM_BINARY'),

    /*
    |--------------------------------------------------------------------------
    | Remote Chrome Instance
    |--------------------------------------------------------------------------
    |
    | Chrome for Testing / puppeteer's bundled browser has no genuine Linux
    | arm64 build, so the Sail PHP image does not run its own Chrome. Instead
    | a dedicated "chrome" service (a native arm64 Chromium image) runs as a
    | container on the same Docker network, with its DevTools protocol port
    | exposed. Browsershot connects to it remotely via setRemoteInstance()
    | instead of launching a local browser process.
    |
    | Chrome's DevTools HTTP endpoint refuses requests whose Host header is
    | not an IP literal or "localhost", so the configured hostname must be
    | resolved to an IP address (e.g. via gethostbyname()) before being
    | passed to setRemoteInstance() — the Docker service name itself will
    | be rejected.
    |
    */

    'chrome' => [
        'host' => env('BROWSERSHOT_CHROME_HOST', 'chrome'),
        'port' => env('BROWSERSHOT_CHROME_PORT', 9222),
    ],

    /*
    |--------------------------------------------------------------------------
    | Shared Temporary Directory
    |--------------------------------------------------------------------------
    |
    | Browsershot writes the HTML it renders to a temporary file and points
    | the browser at it via a file:// URL. Since the browser now runs in a
    | separate "chrome" container, that file must be reachable at the same
    | absolute path from both containers. The "chrome" service mounts this
    | application's codebase read-only at the same path as the app
    | container, so pointing Browsershot's temp directory at a path under
    | storage/app makes the file visible to both.
    |
    */

    'temp_path' => env('BROWSERSHOT_TEMP_PATH', storage_path('app/browsershot-tmp')),

];
