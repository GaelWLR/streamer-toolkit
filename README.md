# Streamer Toolkit

A web app that generates YouTube thumbnails in batches for streamers. You set up a layout once for a series, then
render a thumbnail for every episode. Each render is rebuilt from `layout × series × episode`, so changing a font,
the geometry or the colors never loses the content.

## Features

- Series and episodes with per-episode background images and adjustable framing
- Headless rendering through Browsershot (Chromium), with text that autofits its box
- Templates for video titles and descriptions at the series level
- Streamers with members, so a team can share its series

## Stack

Laravel 13, Inertia, Vue 3, TypeScript, Tailwind CSS, Pest. Local development runs on Laravel Sail (Docker).

## Getting started

```bash
cp .env.example .env
touch database/database.sqlite
docker compose build
./vendor/bin/sail up -d
./vendor/bin/sail composer setup
```

If `vendor/` does not exist yet, run `composer install` first, or run the setup step through
`docker compose run --rm laravel.test composer setup`.

The app is then served on <http://localhost>.

## Quality checks

```bash
./vendor/bin/sail composer ci:check
```

This runs ESLint, Prettier, the TypeScript check, Pint, PHPStan and the Pest suite.

## License

This project is licensed under the [PolyForm Noncommercial License 1.0.0](LICENSE.md). You can use, study and modify
it for personal and other noncommercial purposes. Commercial use, including offering it as a paid service, is not
permitted. If you want to use it commercially, please get in touch through
[GitHub](https://github.com/GaelWLR) first.

Required Notice: Copyright Gaël Weiler (https://github.com/GaelWLR)

The bundled Anton font is licensed under the [SIL Open Font License 1.1](resources/fonts/OFL.txt).
