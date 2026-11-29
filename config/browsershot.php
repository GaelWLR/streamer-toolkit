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
    | Chrome Binary Path
    |--------------------------------------------------------------------------
    |
    | Absolute path to the Chromium executable Browsershot should launch.
    | The Sail PHP image installs a genuine Linux arm64 Chromium build via
    | Playwright and symlinks it to a stable location (see docker/8.3/Dockerfile),
    | which this value points to.
    |
    */

    'chrome_path' => env('BROWSERSHOT_CHROME_PATH', '/usr/local/bin/chromium'),

    /*
    |--------------------------------------------------------------------------
    | No Sandbox
    |--------------------------------------------------------------------------
    |
    | Chromium's own process sandbox requires unprivileged user namespaces,
    | which the container runtime does not grant. Disable it so the browser
    | can launch inside the Sail container.
    |
    */

    'no_sandbox' => (bool) env('BROWSERSHOT_NO_SANDBOX', true),

];
