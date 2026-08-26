<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Node Binary Path
    |--------------------------------------------------------------------------
    |
    | Absolute path to the Node.js binary Browsershot should use to run its
    | headless Chrome bridge. Leave null to let Browsershot resolve "node"
    | from the system PATH.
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
    | Chrome Executable Path
    |--------------------------------------------------------------------------
    |
    | Absolute path to a Chrome/Chromium executable. Puppeteer's bundled
    | chrome-headless-shell is not installed in this environment, so a
    | system Chrome installation must be pointed to explicitly. Leave null
    | to let Browsershot/Puppeteer resolve it automatically.
    |
    */

    'chrome_path' => env('BROWSERSHOT_CHROME_PATH'),

];
