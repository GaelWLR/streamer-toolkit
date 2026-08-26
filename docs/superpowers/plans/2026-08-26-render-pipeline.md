# Thumbnail Render Pipeline — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Generate a batch of thumbnails for a series from a swappable layout, theme and font, rendered pixel-exactly through headless Chrome.

**Architecture:** A layout is a code artifact (Blade view + manifest) declaring a canvas, text boxes and the roles it consumes. A series supplies values for those roles plus the title; an episode supplies the background, its framing and the episode number. A renderer resolves the three into one HTML page, lets an in-page script fit each text to its box, then captures it with Browsershot. Renders are keyed by a hash of the three sources so staleness is computable.

**Tech Stack:** Laravel Sail (Docker), Laravel, Inertia, Vue, Tailwind, Pest, Spatie Browsershot (headless Chromium inside the container), Laravel Queues.

**Spec:** `docs/superpowers/specs/2026-08-26-generateur-miniatures-design.md`

## Global Constraints

- **The project runs in Docker via Laravel Sail.** The host's PHP is never used to run the application or its tests. Every test command is `./vendor/bin/sail test`.
- **Chromium lives in the Sail image.** The stock Sail PHP image ships no browser, so the image is extended with Chromium and fontconfig; Browsershot is pointed at it through a config value backed by an env var, never a literal path.
- **Fonts are embedded, never fetched.** Every font reaches the page as a `data:` URI. No `fonts.googleapis.com`, no `<link>` to a remote host, in preview or in render.
- **A render must never silently substitute a font.** If the requested family is not the one that painted, the render fails loudly.
- **Tenancy from the first model.** Every domain entity belongs to a `user_id`; every query is scoped by policy. No global scopes bypassed "for now".
- **Rendering and publishing are queued.** Never synchronous.
- **User content and generated artifacts go through a Laravel disk.** Uploaded backgrounds,
  rendered PNGs and anything a user produces are read and written through a configured disk,
  never a raw path, so moving to object storage stays a config change. This does NOT cover
  assets shipped with the code — fonts under `resources/fonts`, Blade views, config — which
  are versioned with the repository, will never move to object storage, and are reached the
  idiomatic Laravel way (`resource_path()`, the view finder). Applying the disk rule to them
  is cargo cult, not compliance.
- **No hardcoded font sizes in a layout.** A layout declares boxes; sizes are derived at render time.
- Code and comments in English. Commit messages in English, conventional commits.

---

### Task 1: Scaffold the application

**Files:**
- Create: the Laravel application at the repository root
- Modify: `composer.json`, `package.json`
- Test: `tests/Feature/SmokeTest.php`

**Interfaces:**
- Consumes: nothing
- Produces: a booting Laravel app with Inertia + Vue + Tailwind, Pest as the test runner, and `spatie/browsershot` installed.

- [ ] **Step 1: Check the PHP floor**

Run: `php -v` and compare against the target Laravel release's requirement.
If PHP 8.3.28 is below the floor, install the most recent Laravel release that accepts 8.3 instead. Record the chosen version in this file before continuing.

- [ ] **Step 2: Scaffold into the existing repository**

The repository already exists with commits. Scaffold into a temporary directory and move the files in, so git history is preserved.

```bash
composer create-project laravel/laravel /tmp/st-scaffold
rsync -a --exclude='.git' /tmp/st-scaffold/ .
rm -rf /tmp/st-scaffold
```

Then install the Vue starter kit (Inertia + Vue + Tailwind) following the version's `starter-kits` documentation.

- [ ] **Step 3: Install Pest and Browsershot**

```bash
composer require pestphp/pest --dev --with-all-dependencies
php artisan pest:install
composer require spatie/browsershot
npm install puppeteer
```

- [ ] **Step 4: Write the smoke test**

```php
<?php

use function Pest\Laravel\get;

it('boots and serves the welcome page', function () {
    get('/')->assertSuccessful();
});
```

- [ ] **Step 5: Run the suite**

Run: `./vendor/bin/sail test`
Expected: PASS.

- [ ] **Step 6: Verify Browsershot reaches Chrome**

```php
<?php

use Spatie\Browsershot\Browsershot;

it('captures a png through headless chrome', function () {
    $path = storage_path('app/smoke.png');

    Browsershot::html('<div style="width:100px;height:50px;background:#FF9D5C"></div>')
        ->windowSize(100, 50)
        ->save($path);

    expect(file_exists($path))->toBeTrue();
    [$w, $h] = getimagesize($path);
    expect($w)->toBe(100)->and($h)->toBe(50);
});
```

Run: `./vendor/bin/sail test --filter=chrome`
Expected: PASS. If it fails, resolve the Node/Chrome path before continuing — every later task depends on it.

- [ ] **Step 7: Commit**

```bash
git add -A
git commit -m "chore(scaffold): set up laravel, inertia, vue, pest and browsershot"
```

---

### Task 2: Font catalog

A font is usable only if it can be embedded and its cap-height ratio is known — the ratio is what lets the fitter compute a size from a box height without measuring.

**Files:**
- Create: `app/Rendering/FontCatalog.php`
- Create: `resources/fonts/Anton-Regular.ttf`
- Test: `tests/Unit/Rendering/FontCatalogTest.php`

**Interfaces:**
- Consumes: nothing
- Produces:
  - `FontCatalog::all(): array<string, array{name: string, capHeightRatio: float, file: string}>`
  - `FontCatalog::get(string $key): array` — throws `InvalidArgumentException` on unknown key
  - `FontCatalog::dataUri(string $key): string` — `data:font/ttf;base64,…`
  - `FontCatalog::faceCss(string $key): string` — a complete `@font-face` rule

- [ ] **Step 1: Add the font file**

```bash
mkdir -p resources/fonts
cp ~/Library/Fonts/Anton-Regular.ttf resources/fonts/Anton-Regular.ttf
```

Anton is licensed under the SIL Open Font License; add `resources/fonts/OFL.txt` from the upstream repository alongside it.

- [ ] **Step 2: Write the failing test**

```php
<?php

use App\Rendering\FontCatalog;

it('exposes anton with its cap height ratio', function () {
    $anton = FontCatalog::get('anton');

    expect($anton['name'])->toBe('Anton')
        ->and($anton['capHeightRatio'])->toBe(0.87);
});

it('embeds the font as a data uri', function () {
    expect(FontCatalog::dataUri('anton'))->toStartWith('data:font/ttf;base64,');
});

it('builds a font-face rule that carries the payload inline', function () {
    $css = FontCatalog::faceCss('anton');

    expect($css)->toContain("font-family: 'Anton'")
        ->and($css)->toContain('data:font/ttf;base64,')
        ->and($css)->not->toContain('http');
});

it('rejects an unknown family', function () {
    FontCatalog::get('comic-sans');
})->throws(InvalidArgumentException::class);
```

- [ ] **Step 3: Run it and watch it fail**

Run: `./vendor/bin/sail test --filter=FontCatalog`
Expected: FAIL, `Class "App\Rendering\FontCatalog" not found`.

- [ ] **Step 4: Implement**

```php
<?php

namespace App\Rendering;

use InvalidArgumentException;

class FontCatalog
{
    public const FAMILIES = [
        'anton' => [
            'name' => 'Anton',
            'capHeightRatio' => 0.87,
            'file' => 'Anton-Regular.ttf',
        ],
    ];

    public static function all(): array
    {
        return self::FAMILIES;
    }

    public static function dataUri(string $key): string
    {
        $font = self::get($key);

        return cache()->rememberForever(
            "font-data-uri:{$key}",
            fn () => 'data:font/ttf;base64,'.base64_encode(
                file_get_contents(resource_path('fonts/'.$font['file']))
            )
        );
    }

    public static function faceCss(string $key): string
    {
        $font = self::get($key);

        return sprintf(
            "@font-face { font-family: '%s'; src: url('%s') format('truetype'); font-display: block; }",
            $font['name'],
            self::dataUri($key)
        );
    }

    public static function get(string $key): array
    {
        return self::FAMILIES[$key]
            ?? throw new InvalidArgumentException("Unknown font family [{$key}].");
    }
}
```

- [ ] **Step 5: Run it and watch it pass**

Run: `./vendor/bin/sail test --filter=FontCatalog`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Rendering/FontCatalog.php resources/fonts tests/Unit/Rendering/FontCatalogTest.php
git commit -m "feat(rendering): add embedded font catalog"
```

---

### Task 3: Layout manifest, registry and the diagonal layout

**Files:**
- Create: `app/Rendering/LayoutManifest.php`
- Create: `app/Rendering/TextBox.php`
- Create: `app/Rendering/LayoutRegistry.php`
- Create: `resources/views/thumbnails/diagonal.blade.php`
- Test: `tests/Unit/Rendering/LayoutRegistryTest.php`

**Interfaces:**
- Consumes: `FontCatalog`
- Produces:
  - `TextBox` — readonly: `string $field`, `string $fontRole`, `string $colorRole`, `int $x`, `int $y`, `int $capHeight`, `?int $maxWidth`
  - `LayoutManifest` — readonly: `string $slug`, `int $version`, `int $width`, `int $height`, `array<string, TextBox> $textBoxes`, `array<string> $colorRoles`, `array<string> $fontRoles`, `string $view`

`version` is bumped by hand whenever the layout's Blade view or measurements change. Without it, editing a layout would leave every existing render looking fresh — the spec requires `layout_version` in the hash.
  - `LayoutRegistry::all(): array<string, LayoutManifest>`
  - `LayoutRegistry::get(string $slug): LayoutManifest` — throws `InvalidArgumentException`

Values come from the spec's reference measurements table. Note there is no font size anywhere: only a target cap height and an optional maximum width.

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Rendering\LayoutRegistry;

it('resolves the diagonal layout at youtube thumbnail size', function () {
    $layout = LayoutRegistry::get('diagonal');

    expect($layout->slug)->toBe('diagonal')
        ->and($layout->version)->toBe(1)
        ->and($layout->width)->toBe(1280)
        ->and($layout->height)->toBe(720);
});

it('declares the roles it consumes', function () {
    $layout = LayoutRegistry::get('diagonal');

    expect($layout->colorRoles)->toEqualCanonicalizing(['primary', 'accent', 'outline', 'text'])
        ->and($layout->fontRoles)->toEqualCanonicalizing(['display', 'label']);
});

it('declares text boxes without any font size', function () {
    $title = LayoutRegistry::get('diagonal')->textBoxes['title'];

    expect($title->field)->toBe('title')
        ->and($title->fontRole)->toBe('display')
        ->and($title->colorRole)->toBe('accent')
        ->and($title->x)->toBe(27)
        ->and($title->y)->toBe(32)
        ->and($title->capHeight)->toBe(92)
        ->and($title->maxWidth)->toBe(480);
});

it('rejects an unknown layout', function () {
    LayoutRegistry::get('nope');
})->throws(InvalidArgumentException::class);
```

- [ ] **Step 2: Run it and watch it fail**

Run: `./vendor/bin/sail test --filter=LayoutRegistry`
Expected: FAIL, class not found.

- [ ] **Step 3: Implement the value objects**

```php
<?php

namespace App\Rendering;

readonly class TextBox
{
    public function __construct(
        public string $field,
        public string $fontRole,
        public string $colorRole,
        public int $x,
        public int $y,
        public int $capHeight,
        public ?int $maxWidth = null,
    ) {}
}
```

```php
<?php

namespace App\Rendering;

readonly class LayoutManifest
{
    /**
     * @param  array<string, TextBox>  $textBoxes
     * @param  array<int, string>  $colorRoles
     * @param  array<int, string>  $fontRoles
     */
    public function __construct(
        public string $slug,
        public int $version,
        public int $width,
        public int $height,
        public array $textBoxes,
        public array $colorRoles,
        public array $fontRoles,
        public string $view,
    ) {}
}
```

- [ ] **Step 4: Implement the registry**

```php
<?php

namespace App\Rendering;

use InvalidArgumentException;

class LayoutRegistry
{
    /** @return array<string, LayoutManifest> */
    public static function all(): array
    {
        return [
            'diagonal' => new LayoutManifest(
                slug: 'diagonal',
                version: 1,
                width: 1280,
                height: 720,
                textBoxes: [
                    'title' => new TextBox('title', 'display', 'accent', 27, 32, 92, 480),
                    'label' => new TextBox('label', 'label', 'text', 27, 150, 37),
                    'number' => new TextBox('episode_number', 'display', 'accent', 183, 165, 115),
                ],
                colorRoles: ['primary', 'accent', 'outline', 'text'],
                fontRoles: ['display', 'label'],
                view: 'thumbnails.diagonal',
            ),
        ];
    }

    public static function get(string $slug): LayoutManifest
    {
        return self::all()[$slug]
            ?? throw new InvalidArgumentException("Unknown layout [{$slug}].");
    }
}
```

- [ ] **Step 5: Write the diagonal Blade view**

The two diagonal edges follow `x = 769.7 − 1.5254·y` and `x = 1610.5 − 1.5254·y`. Solving them at the canvas bounds gives the polygon corners below. The frame is painted last so it sits above everything.

```blade
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    {!! $fontFaces !!}

    html, body { margin: 0; padding: 0; background: #000; }

    .thumb {
        position: relative;
        width: {{ $layout->width }}px;
        height: {{ $layout->height }}px;
        overflow: hidden;
        background: #000;
    }

    .thumb__bg {
        position: absolute; inset: 0;
        width: 100%; height: 100%;
        object-fit: cover;
        object-position: {{ $episode->focal_x }}% {{ $episode->focal_y }}%;
        transform: scale({{ $episode->zoom }});
    }

    .shape { position: absolute; inset: 0; background: {{ $colors['primary'] }}; opacity: .94; }
    .shape--tl { clip-path: polygon(0 0, 769.7px 0, 0 504.6px); }
    .shape--br { clip-path: polygon(1280px 216.7px, 1280px 720px, 512.2px 720px); }

    .thumb__frame { position: absolute; inset: 0; border: 6px solid {{ $colors['accent'] }}; }

    .zone {
        position: absolute;
        white-space: nowrap;
        line-height: 1;
    }

    .zone--stroked {
        -webkit-text-stroke: 8px {{ $colors['outline'] }};
        paint-order: stroke fill;
    }

    .zone--logo { position: absolute; }
    .zone--logo img { display: block; width: 100%; }
</style>
</head>
<body>
<div class="thumb">
    <img class="thumb__bg" src="{{ $backgroundUri }}" alt="">
    <div class="shape shape--tl"></div>
    <div class="shape shape--br"></div>

    @foreach ($layout->textBoxes as $key => $box)
        <div class="zone {{ in_array($key, ['title', 'number']) ? 'zone--stroked' : '' }}"
             data-fit
             data-cap-height="{{ $box->capHeight }}"
             data-cap-ratio="{{ $capRatios[$box->fontRole] }}"
             data-max-width="{{ $box->maxWidth ?? '' }}"
             style="left: {{ $box->x }}px; top: {{ $box->y }}px;
                    color: {{ $colors[$box->colorRole] }};
                    font-family: '{{ $fontNames[$box->fontRole] }}';">{{ $values[$key] }}</div>
    @endforeach

    @if ($logoUri)
        <div class="zone--logo" style="left: 867px; top: 493px; width: 334px;">
            <img src="{{ $logoUri }}" alt="">
        </div>
    @endif

    <div class="thumb__frame"></div>
</div>
@include('thumbnails.partials.autofit')
</body>
</html>
```

- [ ] **Step 6: Run the test and watch it pass**

Run: `./vendor/bin/sail test --filter=LayoutRegistry`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Rendering resources/views/thumbnails tests/Unit/Rendering/LayoutRegistryTest.php
git commit -m "feat(rendering): add layout manifest, registry and diagonal layout"
```

---

### Task 4: Text auto-fit script

The height comes from the cap-height ratio arithmetically. The width cannot: it depends on glyph advances, so it is measured in the page. This is the piece that makes fonts and layouts swappable without recalibration.

**Files:**
- Create: `resources/views/thumbnails/partials/autofit.blade.php`
- Test: `tests/Feature/Rendering/AutofitTest.php`

**Interfaces:**
- Consumes: elements carrying `data-fit`, `data-cap-height`, `data-cap-ratio`, `data-max-width`
- Produces: sets `window.__thumbFitDone = true` once every element is fitted. `ThumbnailRenderer` waits on this flag.

- [ ] **Step 1: Write the failing test**

```php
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

it('derives the font size from the cap height when width is not binding', function () {
    $size = Browsershot::html(fitHtml('13', 115, null))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("document.getElementById('z').style.fontSize");

    expect((float) rtrim($size, 'px'))->toBeGreaterThan(131.0)->toBeLessThan(133.0);
});

it('shrinks past the cap height when the text would overflow its box', function () {
    $size = Browsershot::html(fitHtml('A VERY LONG SERIES TITLE INDEED', 92, 480))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("document.getElementById('z').style.fontSize");

    expect((float) rtrim($size, 'px'))->toBeLessThan(105.7);
});

it('keeps the fitted text inside the box', function () {
    $width = Browsershot::html(fitHtml('A VERY LONG SERIES TITLE INDEED', 92, 480))
        ->waitForFunction('window.__thumbFitDone === true')
        ->evaluate("document.getElementById('z').getBoundingClientRect().width");

    expect((float) $width)->toBeLessThanOrEqual(480.0);
});
```

The first expectation encodes the spec's calibration: Anton at cap height 115 lands on 132.2px.

- [ ] **Step 2: Run it and watch it fail**

Run: `./vendor/bin/sail test --filter=Autofit`
Expected: FAIL, the view does not exist.

- [ ] **Step 3: Implement**

```blade
<script>
(() => {
    const fit = (el) => {
        const capHeight = parseFloat(el.dataset.capHeight);
        const capRatio = parseFloat(el.dataset.capRatio);
        const maxWidth = el.dataset.maxWidth ? parseFloat(el.dataset.maxWidth) : null;

        let size = capHeight / capRatio;
        el.style.fontSize = size + 'px';

        if (maxWidth) {
            const width = el.getBoundingClientRect().width;
            if (width > maxWidth) {
                size = size * (maxWidth / width);
                el.style.fontSize = size + 'px';
            }
        }
    };

    const run = () => {
        document.querySelectorAll('[data-fit]').forEach(fit);
        window.__thumbFitDone = true;
    };

    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(run);
    } else {
        run();
    }
})();
</script>
```

The width correction repeats the proportional scale until the box actually contains the text,
bounded to a few attempts. A single pass is not enough: sub-pixel rounding in glyph advances
means text advance is only approximately linear in font size, and the one-shot result can land
a fraction of a pixel over the cap. `document.fonts.ready` is what prevents fitting against a fallback face.

- [ ] **Step 4: Run it and watch it pass**

Run: `./vendor/bin/sail test --filter=Autofit`
Expected: PASS, all three.

- [ ] **Step 5: Commit**

```bash
git add resources/views/thumbnails/partials/autofit.blade.php tests/Feature/Rendering/AutofitTest.php
git commit -m "feat(rendering): fit text to its box from cap height and measured width"
```

---

### Task 5: Domain model

**Files:**
- Create: `database/migrations/*_create_series_table.php`
- Create: `database/migrations/*_create_episodes_table.php`
- Create: `app/Models/Series.php`, `app/Models/Episode.php`
- Create: `app/Policies/SeriesPolicy.php`
- Test: `tests/Feature/SeriesTest.php`

**Interfaces:**
- Consumes: `LayoutRegistry` (validating `layout_slug`), `FontCatalog` (validating font role values)
- Produces:
  - `Series` — `user_id`, `name`, `title`, `layout_slug`, `color_roles` (array cast), `font_roles` (array cast), `version` (int)
  - `Episode` — `series_id`, `number`, `background_path`, `focal_x`, `focal_y`, `zoom`, `version` (int)
  - `Series::episodes(): HasMany`, `Episode::series(): BelongsTo`

`version` is an integer bumped on every save; it feeds `source_hash` in Task 7.

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Models\Episode;
use App\Models\Series;
use App\Models\User;

it('stores role values as arrays', function () {
    $series = Series::factory()->create([
        'color_roles' => ['primary' => 'rgb(43 41 143)', 'accent' => '#FF9D5C', 'outline' => '#000000', 'text' => '#FFFFFF'],
        'font_roles' => ['display' => 'anton', 'label' => 'anton'],
    ]);

    expect($series->fresh()->color_roles['accent'])->toBe('#FF9D5C')
        ->and($series->fresh()->font_roles['display'])->toBe('anton');
});

it('bumps its version on every save', function () {
    $series = Series::factory()->create();
    $before = $series->version;

    $series->update(['title' => 'BLUE PRINCE']);

    expect($series->fresh()->version)->toBe($before + 1);
});

it('scopes series to their owner', function () {
    $mine = Series::factory()->for($me = User::factory()->create())->create();
    Series::factory()->create();

    expect(Series::visibleTo($me)->pluck('id')->all())->toBe([$mine->id]);
});

it('cascades episodes from their series', function () {
    $series = Series::factory()->has(Episode::factory()->count(3))->create();

    expect($series->episodes)->toHaveCount(3);
});
```

- [ ] **Step 2: Run it and watch it fail**

Run: `./vendor/bin/sail test --filter=Series`
Expected: FAIL, model not found.

- [ ] **Step 3: Write the migrations**

```php
Schema::create('series', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('name');
    $table->string('title');
    $table->string('layout_slug');
    $table->json('color_roles');
    $table->json('font_roles');
    $table->unsignedInteger('version')->default(1);
    $table->timestamps();
});
```

```php
Schema::create('episodes', function (Blueprint $table) {
    $table->id();
    $table->foreignId('series_id')->constrained()->cascadeOnDelete();
    $table->string('number');
    $table->string('background_path')->nullable();
    $table->unsignedTinyInteger('focal_x')->default(50);
    $table->unsignedTinyInteger('focal_y')->default(50);
    $table->decimal('zoom', 4, 2)->default(1.00);
    $table->unsignedInteger('version')->default(1);
    $table->timestamps();
});
```

- [ ] **Step 4: Write the models**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Series extends Model
{
    use HasFactory;

    protected $table = 'series';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn (Series $series) => $series->version = $series->getOriginal('version') + 1);
    }

    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'color_roles' => 'array',
            'font_roles' => 'array',
        ];
    }
}
```

`Episode` mirrors this: `$guarded = []`, the same `updating` version bump, a `series(): BelongsTo`, and casts `focal_x`/`focal_y` to integer and `zoom` to float. Write factories for both.

- [ ] **Step 5: Write the policy**

```php
<?php

namespace App\Policies;

use App\Models\Series;
use App\Models\User;

class SeriesPolicy
{
    public function delete(User $user, Series $series): bool
    {
        return $this->view($user, $series);
    }

    public function update(User $user, Series $series): bool
    {
        return $this->view($user, $series);
    }

    public function view(User $user, Series $series): bool
    {
        return $series->user_id === $user->id;
    }
}
```

- [ ] **Step 6: Run it and watch it pass**

Run: `./vendor/bin/sail test --filter=Series`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add database/migrations app/Models app/Policies database/factories tests/Feature/SeriesTest.php
git commit -m "feat(model): add series and episodes with tenancy and versioning"
```

---

### Task 6: The renderer

**Files:**
- Create: `app/Rendering/RenderContext.php`
- Create: `app/Rendering/ThumbnailRenderer.php`
- Create: `app/Rendering/BrowsershotFactory.php`
- Modify: `resources/views/thumbnails/diagonal.blade.php` — delete the unused `$fitId` line
- Create: `app/Rendering/FontMismatchException.php`
- Modify: `tests/Feature/SmokeTest.php` — consume the factory instead of wiring Browsershot inline
- Test: `tests/Feature/Rendering/ThumbnailRendererTest.php`

**Carried from Task 4's review (two Minors, promoted):** the autofit script currently fails
silently in two ways, both against this project's stated rule that a wrong render must never
pass quietly. First, when the bounded correction loop exhausts its attempts the text is left
overflowing its box with no signal. Second, if `fit()` throws mid-loop the completion flag is
never set and the caller sees only a bare Browsershot timeout, pointing nowhere near the cause.

Fix both as part of this task: have the script collect overflowing zones into
`window.__thumbFitOverflow` (an array of zone keys) and record a thrown error in
`window.__thumbFitError` while still setting `window.__thumbFitDone`, so the wait always
terminates. `ThumbnailRenderer` then reads both after the wait and throws a named exception
naming the offending zone. Also fix `if (maxWidth)` to `if (maxWidth !== null)` so a zero
max width is a real cap rather than silently unbounded.

**Carried from Task 1's review (Important):** Task 1 left the Browsershot container wiring
— custom temp path, host resolution, `setRemoteInstance()` — inline in `SmokeTest.php`, the
only place in the repository that performs it. `ThumbnailRenderer` must NOT reimplement it.
Extract it into `BrowsershotFactory::make(): Browsershot`, reading `config/browsershot.php`,
and make both the smoke test and the renderer consume that single path. A renderer that
builds its own Browsershot instance is a failed review: the passing smoke test would again
prove nothing about the application path.

**Interfaces:**
- Consumes: `LayoutRegistry`, `FontCatalog`, `Series`, `Episode`, the autofit partial
- Produces:
  - `RenderContext::for(Episode $episode): self` — resolves layout, roles and values
  - `RenderContext::html(): string`
  - `ThumbnailRenderer::render(Episode $episode): string` — returns PNG bytes, throws `FontMismatchException` if a requested family did not paint

`RenderContext` is where the spec's "missing role → default, unused role → ignored" rule lives.

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Models\Episode;
use App\Models\Series;
use App\Rendering\ThumbnailRenderer;

function pixel(string $png, int $x, int $y): string
{
    $im = imagecreatefromstring($png);
    $rgb = imagecolorat($im, $x, $y);

    return sprintf('#%02X%02X%02X', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
}

beforeEach(function () {
    $this->episode = Episode::factory()->for(
        Series::factory()->create([
            'title' => 'BLUE PRINCE',
            'layout_slug' => 'diagonal',
            'color_roles' => ['primary' => 'rgb(43 41 143)', 'accent' => '#FF9D5C', 'outline' => '#000000', 'text' => '#FFFFFF'],
            'font_roles' => ['display' => 'anton', 'label' => 'anton'],
        ])
    )->create(['number' => '13']);
});

it('renders at the layout canvas size', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    [$w, $h] = getimagesizefromstring($png);
    expect($w)->toBe(1280)->and($h)->toBe(720);
});

it('paints the frame in the accent role', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    expect(pixel($png, 2, 360))->toBe('#FF9D5C')
        ->and(pixel($png, 640, 2))->toBe('#FF9D5C');
});

it('paints the diagonal surfaces on the correct side of the edge', function () {
    $png = app(ThumbnailRenderer::class)->render($this->episode);

    // x = 769.7 - 1.5254*y ; at y=400 the edge sits at x≈159
    expect(pixel($png, 140, 400))->not->toBe(pixel($png, 180, 400));
});

it('falls back to a default when the series omits a role the layout needs', function () {
    $this->episode->series->update(['color_roles' => ['accent' => '#FF9D5C']]);

    $png = app(ThumbnailRenderer::class)->render($this->episode);

    expect(getimagesizefromstring($png)[0])->toBe(1280);
});

it('reports no missing font for a family the catalog embeds', function () {
    expect(app(ThumbnailRenderer::class)->missingFonts($this->episode))->toBe([]);
});
```

- [ ] **Step 2: Run it and watch it fail**

Run: `./vendor/bin/sail test --filter=ThumbnailRenderer`
Expected: FAIL, class not found.

- [ ] **Step 3: Implement `RenderContext`**

```php
<?php

namespace App\Rendering;

use App\Models\Episode;
use Illuminate\Support\Facades\Storage;

class RenderContext
{
    public const DEFAULT_COLORS = [
        'primary' => '#000000',
        'accent' => '#FFFFFF',
        'outline' => '#000000',
        'text' => '#FFFFFF',
    ];

    public const DEFAULT_FONT = 'anton';

    private function __construct(
        public readonly Episode $episode,
        public readonly LayoutManifest $layout,
    ) {}

    public static function for(Episode $episode): self
    {
        return new self($episode, LayoutRegistry::get($episode->series->layout_slug));
    }

    public function html(): string
    {
        return view($this->layout->view, [
            'layout' => $this->layout,
            'episode' => $this->episode,
            'colors' => $this->colors(),
            'fontNames' => $this->fontNames(),
            'capRatios' => $this->capRatios(),
            'fontFaces' => $this->fontFaces(),
            'values' => $this->values(),
            'backgroundUri' => $this->backgroundUri(),
            'logoUri' => null,
        ])->render();
    }

    /** @return array<string, string> */
    private function capRatios(): array
    {
        return collect($this->fontKeys())
            ->map(fn (string $key) => FontCatalog::get($key)['capHeightRatio'])
            ->all();
    }

    /** @return array<string, string> */
    private function colors(): array
    {
        $declared = $this->episode->series->color_roles ?? [];

        return collect($this->layout->colorRoles)
            ->mapWithKeys(fn (string $role) => [
                $role => $declared[$role] ?? self::DEFAULT_COLORS[$role] ?? '#FFFFFF',
            ])
            ->all();
    }

    private function backgroundUri(): ?string
    {
        $path = $this->episode->background_path;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:'.Storage::disk('local')->mimeType($path)
            .';base64,'.base64_encode(Storage::disk('local')->get($path));
    }

    private function fontFaces(): string
    {
        return collect($this->fontKeys())
            ->unique()
            ->map(fn (string $key) => FontCatalog::faceCss($key))
            ->implode("\n");
    }

    /** @return array<int, string> */
    public function fontFamilies(): array
    {
        return array_values(array_unique($this->fontKeys()));
    }

    /** @return array<string, string> */
    private function fontKeys(): array
    {
        $declared = $this->episode->series->font_roles ?? [];

        return collect($this->layout->fontRoles)
            ->mapWithKeys(fn (string $role) => [$role => $declared[$role] ?? self::DEFAULT_FONT])
            ->all();
    }

    /** @return array<string, string> */
    private function fontNames(): array
    {
        return collect($this->fontKeys())
            ->map(fn (string $key) => FontCatalog::get($key)['name'])
            ->all();
    }

    /** @return array<string, string> */
    private function values(): array
    {
        $source = [
            'title' => $this->episode->series->title,
            'episode_number' => $this->episode->number,
            'label' => 'ÉPISODE',
        ];

        return collect($this->layout->textBoxes)
            ->map(fn (TextBox $box) => $source[$box->field] ?? '')
            ->all();
    }
}
```

Note the `label` text box binds to a `label` field that no entity supplies, so it resolves from the static source map — the layout's own wording. Field keys that resolve to nothing render empty, which is the spec's stated behaviour.

- [ ] **Step 4: Implement the renderer**

Verifying fonts and capturing the page are two separate Chrome runs, so the check must not
run per episode: the font set depends on the series, not the episode. It is probed once on a
minimal page and remembered.

```php
<?php

namespace App\Rendering;

use App\Models\Episode;
use Spatie\Browsershot\Browsershot;

class ThumbnailRenderer
{
    public function render(Episode $episode): string
    {
        $context = RenderContext::for($episode);

        if ($missing = $this->missingFonts($episode)) {
            throw new FontMismatchException(
                'Requested font(s) did not load: '.implode(', ', $missing)
            );
        }

        return Browsershot::html($context->html())
            ->windowSize($context->layout->width, $context->layout->height)
            ->deviceScaleFactor(1)
            ->waitForFunction('window.__thumbFitDone === true', 100, 10000)
            ->screenshot();
    }

    /**
     * Families the browser could not resolve from the embedded payload.
     *
     * @return array<int, string>
     */
    public function missingFonts(Episode $episode): array
    {
        $families = RenderContext::for($episode)->fontFamilies();
        sort($families);

        return cache()->remember(
            'font-probe:'.md5(implode(',', $families)),
            now()->addHour(),
            function () use ($families) {
                $faces = collect($families)
                    ->map(fn (string $key) => FontCatalog::faceCss($key))
                    ->implode("\n");

                $names = collect($families)
                    ->map(fn (string $key) => FontCatalog::get($key)['name'])
                    ->values();

                $probe = $names
                    ->map(fn (string $name) => "<span style=\"font-family:'{$name}'\">A</span>")
                    ->implode('');

                $result = Browsershot::html("<style>{$faces}</style>{$probe}")
                    ->waitForFunction('document.fonts.status === "loaded"', 100, 10000)
                    ->evaluate(sprintf(
                        'JSON.stringify(%s.filter(f => !document.fonts.check("16px " + f)))',
                        json_encode($names->all())
                    ));

                return json_decode($result, true) ?: [];
            }
        );
    }
}
```

```php
<?php

namespace App\Rendering;

use RuntimeException;

class FontMismatchException extends RuntimeException {}
```

- [ ] **Step 5: Run it and watch it pass**

Run: `./vendor/bin/sail test --filter=ThumbnailRenderer`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Rendering tests/Feature/Rendering/ThumbnailRendererTest.php
git commit -m "feat(rendering): render an episode thumbnail through headless chrome"
```

---

### Task 7: Renders, staleness and the batch

**Files:**
- Create: `database/migrations/*_create_renders_table.php`
- Create: `app/Models/Render.php`
- Create: `app/Jobs/RenderThumbnail.php`
- Create: `app/Rendering/SourceHash.php`
- Test: `tests/Feature/Rendering/RenderBatchTest.php`

**Also carried into this task, from Task 6's review:**

- **`tests/Feature/Rendering/AutofitTest.php` still wires Browsershot inline** (`fitBrowsershot()`),
  duplicating exactly what `BrowsershotFactory` was created to centralise. It re-creates the blind
  spot Task 1's review found: a change to the factory would not be exercised by the very test
  covering the script the renderer depends on. Make it consume `BrowsershotFactory`.
- **Remove the unused `el.dataset.zone` hook** from `resources/views/thumbnails/partials/autofit.blade.php`.
  No view sets it, and `ThumbnailRenderer::assertFit()` casts it with `(int)`, so a future
  non-numeric value would cast to `0` and name the wrong zone in the exception — a misleading
  diagnostic in the one place built to give a precise one.
- **Cache the overflow guard the way the font probe is cached.** A render currently costs two
  Chrome launches because reading the fit globals needs its own `evaluate()`. Overflow is
  deterministic for a given (text, box, font) triple, and the title lives on the series, so it is
  identical across every episode of a batch — only the bounded episode number varies. Key the
  guard on that signature so a batch pays for it once instead of once per episode.

**Interfaces:**
- Consumes: `ThumbnailRenderer`, `Series`, `Episode`, `BrowsershotFactory`
- Produces:
  - `SourceHash::for(Episode $episode): string`
  - `Render` — `episode_id`, `layout_slug`, `source_hash`, `output_path`, `status` (`pending|done|failed`)
  - `Render::isStale(): bool`
  - `RenderThumbnail` queued job, dispatched one per episode

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Jobs\RenderThumbnail;
use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
use App\Rendering\SourceHash;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

it('changes the source hash when the series theme changes', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $before = SourceHash::for($episode);

    $episode->series->update(['color_roles' => ['accent' => '#000000']]);

    expect(SourceHash::for($episode->fresh()))->not->toBe($before);
});

it('changes the source hash when the episode changes', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $before = SourceHash::for($episode);

    $episode->update(['number' => '14']);

    expect(SourceHash::for($episode->fresh()))->not->toBe($before);
});

it('marks a render stale once its sources move on', function () {
    $episode = Episode::factory()->for(Series::factory())->create();
    $render = Render::factory()->for($episode)->create(['source_hash' => SourceHash::for($episode)]);

    expect($render->isStale())->toBeFalse();

    $episode->update(['number' => '14']);

    expect($render->fresh()->isStale())->toBeTrue();
});

it('writes a png to the disk and marks the render done', function () {
    Storage::fake('renders');
    $episode = Episode::factory()->for(Series::factory())->create();

    (new RenderThumbnail($episode))->handle(app(App\Rendering\ThumbnailRenderer::class));

    $render = Render::where('episode_id', $episode->id)->sole();
    expect($render->status)->toBe('done')
        ->and(Storage::disk('renders')->exists($render->output_path))->toBeTrue();
});

it('queues one job per episode in a batch', function () {
    Bus::fake();
    $series = Series::factory()->has(Episode::factory()->count(4))->create();

    $series->episodes->each(fn (Episode $e) => RenderThumbnail::dispatch($e));

    Bus::assertDispatchedTimes(RenderThumbnail::class, 4);
});
```

- [ ] **Step 2: Run it and watch it fail**

Run: `./vendor/bin/sail test --filter=RenderBatch`
Expected: FAIL, class not found.

- [ ] **Step 3: Implement the hash**

```php
<?php

namespace App\Rendering;

use App\Models\Episode;

class SourceHash
{
    public static function for(Episode $episode): string
    {
        $layout = LayoutRegistry::get($episode->series->layout_slug);

        return hash('xxh128', implode(':', [
            $layout->slug,
            $layout->version,
            $episode->series->version,
            $episode->version,
        ]));
    }
}
```

- [ ] **Step 4: Write the migration and model**

```php
Schema::create('renders', function (Blueprint $table) {
    $table->id();
    $table->foreignId('episode_id')->constrained()->cascadeOnDelete();
    $table->string('layout_slug');
    $table->string('source_hash', 64);
    $table->string('output_path')->nullable();
    $table->string('status')->default('pending');
    $table->text('error')->nullable();
    $table->timestamps();

    $table->index(['episode_id', 'source_hash']);
});
```

```php
<?php

namespace App\Models;

use App\Rendering\SourceHash;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Render extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }

    public function isStale(): bool
    {
        return $this->source_hash !== SourceHash::for($this->episode);
    }
}
```

- [ ] **Step 5: Write the Render factory**

```php
<?php

namespace Database\Factories;

use App\Models\Episode;
use Illuminate\Database\Eloquent\Factories\Factory;

class RenderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'episode_id' => Episode::factory(),
            'layout_slug' => 'diagonal',
            'source_hash' => str_repeat('0', 32),
            'status' => 'pending',
        ];
    }
}
```

- [ ] **Step 6: Write the job**

```php
<?php

namespace App\Jobs;

use App\Models\Episode;
use App\Models\Render;
use App\Rendering\SourceHash;
use App\Rendering\ThumbnailRenderer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderThumbnail implements ShouldQueue
{
    use Queueable;

    public function __construct(public Episode $episode) {}

    public function handle(ThumbnailRenderer $renderer): void
    {
        $render = Render::create([
            'episode_id' => $this->episode->id,
            'layout_slug' => $this->episode->series->layout_slug,
            'source_hash' => SourceHash::for($this->episode),
            'status' => 'pending',
        ]);

        try {
            $path = "series/{$this->episode->series_id}/episode-{$this->episode->id}.png";
            Storage::disk('renders')->put($path, $renderer->render($this->episode));

            $render->update(['output_path' => $path, 'status' => 'done']);
        } catch (Throwable $e) {
            $render->update(['status' => 'failed', 'error' => $e->getMessage()]);

            throw $e;
        }
    }
}
```

The failure path writes the reason to the row before rethrowing — a failed render is visible in the UI, never a silent gap.

- [ ] **Step 7: Configure the disk**

Add to `config/filesystems.php`:

```php
'renders' => [
    'driver' => 'local',
    'root' => storage_path('app/renders'),
    'throw' => true,
],
```

- [ ] **Step 8: Run it and watch it pass**

Run: `./vendor/bin/sail test --filter=RenderBatch`
Expected: PASS.

- [ ] **Step 9: Commit**

```bash
git add database/migrations app/Models/Render.php app/Jobs app/Rendering/SourceHash.php config/filesystems.php database/factories tests/Feature/Rendering/RenderBatchTest.php
git commit -m "feat(rendering): queue batch renders with staleness tracking"
```

---

## What this plan does not cover

Deliberately out of scope here, each needing its own plan:

- **YouTube publishing** — OAuth, `channel_connections`, the quota ledger, `publications`. Depends on this plan's renders existing.
- **Profile pictures and banners** — further layouts with other canvas sizes and safe zones. Depends on the layout registry.
- **The palette tool** — independent; feeds `color_roles`.
- **The Inertia interface** — series and episode screens, live preview, the upload flow. Worth its own plan once the pipeline is proven from tests.
