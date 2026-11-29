# Édition des épisodes — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rendre un épisode créable à l'unité sans image puis éditable — numéro, image, cadrage manipulable, métadonnées YouTube — avec des gabarits de titre et de description au niveau série.

**Architecture:** L'aperçu charge la vue Blade réelle dans un `<iframe>` : le cadrage se manipule en poussant trois variables CSS par `postMessage`, sans rechargement et sans dupliquer la géométrie du layout. Les métadonnées vidéo sont de nouvelles colonnes délibérément exclues du calcul de version, ce qui impose de corriger d'abord le versionnement, aujourd'hui déclenché par n'importe quelle écriture.

**Tech Stack:** Laravel 13, Inertia, Vue 3, Tailwind v4, shadcn-vue, Pest, PHPStan niveau 7, Laravel Sail.

**Spec:** `docs/superpowers/specs/2026-09-06-edition-episodes-design.md`

## Global Constraints

- Tout le code et tous les commentaires en anglais. Les textes affichés à l'utilisateur sont en français.
- Ordre des méthodes : dans un contrôleur Laravel, les méthodes CRUD d'abord dans l'ordre conventionnel (`index`, `create`, `store`, `show`, `edit`, `update`, `destroy`), puis les publiques personnalisées par ordre alphabétique, puis les protégées, puis les privées. Partout ailleurs : par visibilité (public → protected → private) puis alphabétique.
- Pas de commentaire en ligne sauf si le plan en fournit un explicitement.
- Toute commande passe par Sail : `./vendor/bin/sail ...`.
- Chaque tâche finit sur `./vendor/bin/sail artisan test --parallel`, `./vendor/bin/sail bin phpstan analyse` et `./vendor/bin/sail pint` au vert. (Le wrapper Sail de ce projet ne relaie pas un chemin binaire arbitraire : `sail bin <outil>` et `sail pint` sont les formes qui marchent.)
- Les attributs qui comptent pour l'image sont, et restent : `Episode` → `number`, `background_path`, `focal_x`, `focal_y`, `zoom` ; `Series` → `title`, `layout_slug`, `color_roles`, `font_roles`.
- Une seule variable de gabarit est déclarée : `{{ number }}`.
- `zoom` est borné entre 1.00 et 3.00.

---

### Task 1: Versionnement sélectif

Aujourd'hui `Episode` et `Series` incrémentent `version` à chaque écriture, et `version` entre dans le `source_hash`. Renommer une série périme donc toutes ses miniatures alors que `name` n'est jamais peint. La tâche suivante ajoute des colonnes de métadonnées : sans ce correctif, corriger une description relancerait un rendu Chrome par épisode.

**Files:**
- Modify: `app/Models/Episode.php`
- Modify: `app/Models/Series.php`
- Test: `tests/Feature/Models/VersioningTest.php` (create)

**Interfaces:**
- Consumes: rien.
- Produces: `Episode::RENDER_ATTRIBUTES` et `Series::RENDER_ATTRIBUTES`, deux `array<int, string>` publiques. Les tâches suivantes s'y réfèrent pour décider si une nouvelle colonne périme le rendu.

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Models\Episode;
use App\Models\Series;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('bumps the series version when a painted attribute changes', function () {
    $series = Series::factory()->create(['version' => 1]);

    $series->update(['title' => 'NOUVEAU TITRE']);

    expect($series->fresh()->version)->toBe(2);
});

it('leaves the series version alone when only its admin name changes', function () {
    $series = Series::factory()->create(['version' => 1]);

    $series->update(['name' => 'Un autre nom']);

    expect($series->fresh()->version)->toBe(1);
});

it('bumps the episode version when its framing changes', function () {
    $episode = Episode::factory()->create(['version' => 1]);

    $episode->update(['focal_x' => 70]);

    expect($episode->fresh()->version)->toBe(2);
});

it('does not bump a version when the update changes nothing', function () {
    $series = Series::factory()->create(['version' => 1, 'title' => 'MEME TITRE']);

    $series->update(['title' => 'MEME TITRE']);

    expect($series->fresh()->version)->toBe(1);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test tests/Feature/Models/VersioningTest.php`
Expected: FAIL — « leaves the series version alone when only its admin name changes » obtient 2 au lieu de 1.

- [ ] **Step 3: Write minimal implementation**

Dans `app/Models/Series.php`, ajouter la constante juste après la déclaration de classe, avant `$table` :

```php
    /**
     * Attributes that change the rendered image. Everything else — the admin
     * name, the YouTube metadata templates — leaves existing renders valid, so
     * writing to it must not bump the version that feeds the source hash.
     *
     * @var array<int, string>
     */
    public const RENDER_ATTRIBUTES = ['title', 'layout_slug', 'color_roles', 'font_roles'];
```

et remplacer le hook :

```php
        static::updating(function (Series $series) {
            if ($series->isDirty(self::RENDER_ATTRIBUTES)) {
                $series->version = (int) $series->getOriginal('version') + 1;
            }
        });
```

Dans `app/Models/Episode.php`, même chose :

```php
    /**
     * Attributes that change the rendered image. The YouTube metadata columns
     * are deliberately absent: editing a description must not invalidate a PNG.
     *
     * @var array<int, string>
     */
    public const RENDER_ATTRIBUTES = ['number', 'background_path', 'focal_x', 'focal_y', 'zoom'];
```

```php
        static::updating(function (Episode $episode) {
            if ($episode->isDirty(self::RENDER_ATTRIBUTES)) {
                $episode->version = (int) $episode->getOriginal('version') + 1;
            }
        });
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `./vendor/bin/sail artisan test --parallel`
Expected: PASS, y compris les tests existants de régénération sélective.

- [ ] **Step 5: Commit**

```bash
git add app/Models/Episode.php app/Models/Series.php tests/Feature/Models/VersioningTest.php
git commit -m "fix(render): bump a version only when the image actually changes"
```

---

### Task 2: Colonnes de métadonnées vidéo et analyse de l'identifiant

**Files:**
- Create: `database/migrations/2026_09_06_000000_add_video_metadata_to_series_and_episodes.php`
- Create: `app/Support/YoutubeVideoId.php`
- Modify: `app/Models/Episode.php` (bloc `@property`)
- Modify: `app/Models/Series.php` (bloc `@property`)
- Test: `tests/Unit/Support/YoutubeVideoIdTest.php` (create)

**Interfaces:**
- Consumes: rien.
- Produces: `YoutubeVideoId::parse(string $input): ?string` — rend l'identifiant à 11 caractères, ou `null` si l'entrée n'est reconnue sous aucune forme acceptée.

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Support\YoutubeVideoId;

it('accepts a bare identifier', function () {
    expect(YoutubeVideoId::parse('dQw4w9WgXcQ'))->toBe('dQw4w9WgXcQ');
});

it('accepts the published url shapes', function (string $input) {
    expect(YoutubeVideoId::parse($input))->toBe('dQw4w9WgXcQ');
})->with([
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s',
    'https://youtu.be/dQw4w9WgXcQ',
    'https://www.youtube.com/shorts/dQw4w9WgXcQ',
]);

it('trims surrounding whitespace', function () {
    expect(YoutubeVideoId::parse('  dQw4w9WgXcQ  '))->toBe('dQw4w9WgXcQ');
});

it('rejects anything it cannot recognise', function (string $input) {
    expect(YoutubeVideoId::parse($input))->toBeNull();
})->with([
    'https://vimeo.com/123456',
    'dQw4w9WgXc',
    'dQw4w9WgXcQQ',
    'https://www.youtube.com/watch?list=PL123',
    '',
]);
```

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test tests/Unit/Support/YoutubeVideoIdTest.php`
Expected: FAIL — « Class "App\Support\YoutubeVideoId" not found ».

- [ ] **Step 3: Write minimal implementation**

`app/Support/YoutubeVideoId.php` :

```php
<?php

namespace App\Support;

/**
 * Accepts what a user actually has to hand — a full URL copied from the address
 * bar, or the identifier alone — and stores one canonical form.
 */
class YoutubeVideoId
{
    private const ID = '[A-Za-z0-9_-]{11}';

    private const PATTERNS = [
        '#^'.self::ID.'$#',
        '#[?&]v=('.self::ID.')(?:[&#]|$)#',
        '#youtu\.be/('.self::ID.')(?:[?&#/]|$)#',
        '#youtube\.com/shorts/('.self::ID.')(?:[?&#/]|$)#',
    ];

    public static function parse(string $input): ?string
    {
        $input = trim($input);

        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $input, $matches) === 1) {
                return $matches[1] ?? $matches[0];
            }
        }

        return null;
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `./vendor/bin/sail artisan test tests/Unit/Support/YoutubeVideoIdTest.php`
Expected: PASS.

- [ ] **Step 5: Write the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('series', function (Blueprint $table) {
            $table->string('video_title_template')->nullable();
            $table->text('video_description_template')->nullable();
        });

        Schema::table('episodes', function (Blueprint $table) {
            $table->string('video_title')->nullable();
            $table->text('video_description')->nullable();
            $table->string('youtube_video_id', 11)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('series', function (Blueprint $table) {
            $table->dropColumn(['video_title_template', 'video_description_template']);
        });

        Schema::table('episodes', function (Blueprint $table) {
            $table->dropColumn(['video_title', 'video_description', 'youtube_video_id']);
        });
    }
};
```

- [ ] **Step 6: Declare the new properties**

Dans le bloc `@property` de `app/Models/Series.php`, après `font_roles` :

```php
 * @property string|null $video_title_template
 * @property string|null $video_description_template
```

Dans celui de `app/Models/Episode.php`, après `zoom` :

```php
 * @property string|null $video_title
 * @property string|null $video_description
 * @property string|null $youtube_video_id
```

- [ ] **Step 7: Run migration and the whole suite**

Run: `./vendor/bin/sail artisan migrate && ./vendor/bin/sail artisan test --parallel`
Expected: migration appliquée, suite au vert. Les nouvelles colonnes n'étant dans aucun `RENDER_ATTRIBUTES`, aucun rendu existant n'est périmé.

- [ ] **Step 8: Commit**

```bash
git add database/migrations app/Support/YoutubeVideoId.php app/Models tests/Unit/Support/YoutubeVideoIdTest.php
git commit -m "feat(episodes): store youtube metadata alongside episodes and series"
```

---

### Task 3: Résolution des gabarits de métadonnées

La série porte un gabarit interpolé ; l'épisode porte une surcharge prise telle quelle, sans interpolation. Une surcharge est une valeur finale, pas un second gabarit.

**Files:**
- Create: `app/Support/VideoMetadata.php`
- Test: `tests/Unit/Support/VideoMetadataTest.php` (create)

**Interfaces:**
- Consumes: `Episode`, `Series` avec les colonnes de la tâche 2.
- Produces:
  - `VideoMetadata::VARIABLES` — `array<int, string>`, vaut `['number']`.
  - `VideoMetadata::title(Episode $episode): ?string`
  - `VideoMetadata::description(Episode $episode): ?string`
  - `VideoMetadata::unknownVariables(?string $template): array<int, string>` — les noms de variables présents dans un gabarit et absents de `VARIABLES`.

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Models\Episode;
use App\Models\Series;
use App\Support\VideoMetadata;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('interpolates the series template with the episode number', function () {
    $series = Series::factory()->create(['video_title_template' => 'Blue Prince — Épisode {{ number }}']);
    $episode = Episode::factory()->for($series)->create(['number' => '13', 'video_title' => null]);

    expect(VideoMetadata::title($episode))->toBe('Blue Prince — Épisode 13');
});

it('takes an episode override verbatim, without interpolating it', function () {
    $series = Series::factory()->create(['video_title_template' => 'Épisode {{ number }}']);
    $episode = Episode::factory()->for($series)->create([
        'number' => '13',
        'video_title' => 'Le donjon secret {{ number }}',
    ]);

    expect(VideoMetadata::title($episode))->toBe('Le donjon secret {{ number }}');
});

it('returns null when neither the series nor the episode says anything', function () {
    $series = Series::factory()->create(['video_title_template' => null]);
    $episode = Episode::factory()->for($series)->create(['video_title' => null]);

    expect(VideoMetadata::title($episode))->toBeNull();
});

it('tolerates spacing inside the delimiters', function () {
    $series = Series::factory()->create(['video_description_template' => "Épisode {{number}}.\nÉpisode {{  number  }}."]);
    $episode = Episode::factory()->for($series)->create(['number' => '7', 'video_description' => null]);

    expect(VideoMetadata::description($episode))->toBe("Épisode 7.\nÉpisode 7.");
});

it('lists the variables a template names that do not exist', function () {
    expect(VideoMetadata::unknownVariables('{{ number }} de {{ saison }} et {{ number }}'))
        ->toBe(['saison']);
});

it('lists nothing for a template with no variables at all', function () {
    expect(VideoMetadata::unknownVariables('Un titre fixe'))->toBe([])
        ->and(VideoMetadata::unknownVariables(null))->toBe([]);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test tests/Unit/Support/VideoMetadataTest.php`
Expected: FAIL — « Class "App\Support\VideoMetadata" not found ».

- [ ] **Step 3: Write minimal implementation**

```php
<?php

namespace App\Support;

use App\Models\Episode;

/**
 * The series carries a template; an episode carries an override taken verbatim.
 * An override is a final value, never a second template — that is what lets the
 * form show either a fixed string or the template's result, with no third case.
 */
class VideoMetadata
{
    /** @var array<int, string> */
    public const VARIABLES = ['number'];

    private const PLACEHOLDER = '/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*\}\}/';

    public static function description(Episode $episode): ?string
    {
        return self::resolve(
            $episode->video_description,
            $episode->series->video_description_template,
            $episode,
        );
    }

    public static function title(Episode $episode): ?string
    {
        return self::resolve(
            $episode->video_title,
            $episode->series->video_title_template,
            $episode,
        );
    }

    /** @return array<int, string> */
    public static function unknownVariables(?string $template): array
    {
        if ($template === null) {
            return [];
        }

        preg_match_all(self::PLACEHOLDER, $template, $matches);

        return array_values(array_unique(array_diff($matches[1], self::VARIABLES)));
    }

    private static function resolve(?string $override, ?string $template, Episode $episode): ?string
    {
        if ($override !== null && $override !== '') {
            return $override;
        }

        if ($template === null || $template === '') {
            return null;
        }

        return (string) preg_replace_callback(
            self::PLACEHOLDER,
            fn (array $matches) => self::value($matches[1], $episode),
            $template,
        );
    }

    private static function value(string $variable, Episode $episode): string
    {
        return match ($variable) {
            'number' => $episode->number,
            default => '',
        };
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `./vendor/bin/sail artisan test tests/Unit/Support/VideoMetadataTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Support/VideoMetadata.php tests/Unit/Support/VideoMetadataTest.php
git commit -m "feat(episodes): resolve video metadata from a series template"
```

---

### Task 4: Rendre un épisode sans image

`RenderContext::backgroundUri()` lève aujourd'hui `MissingBackgroundException` dans deux cas très différents. Il faut séparer l'absence voulue de la corruption.

**Files:**
- Modify: `app/Rendering/RenderContext.php`
- Modify: `resources/views/thumbnails/diagonal.blade.php`
- Test: `tests/Feature/Rendering/ThumbnailRendererTest.php`

**Interfaces:**
- Consumes: `Episode`.
- Produces: `RenderContext::html()` accepte désormais un épisode sans `background_path` ; la vue reçoit `$backgroundUri === null` et n'émet aucune balise `<img>`.

- [ ] **Step 1: Write the failing test**

À ajouter à `tests/Feature/Rendering/ThumbnailRendererTest.php` :

```php
it('renders an episode that has no background image at all', function () {
    $series = Series::factory()->create([
        'title' => 'SANS IMAGE',
        'color_roles' => ['primary' => '#2B298F', 'accent' => '#FF9D5C', 'outline' => '#000000', 'text' => '#FFFFFF'],
    ]);
    $episode = Episode::factory()->for($series)->withoutBackground()->create(['number' => '4']);

    $png = app(ThumbnailRenderer::class)->render($episode);

    [$width, $height] = getimagesizefromstring($png);

    // The frame is 6px wide on a 1280x720 canvas, so it owns x in [0,5] and
    // [1274,1279]. (1000, 100) falls outside both diagonal shapes, leaving the
    // layout's own black backdrop where the image would have been.
    expect([$width, $height])->toBe([1280, 720])
        ->and(pixel($png, 1277, 360))->toBe('#FF9D5C')
        ->and(pixel($png, 1000, 100))->toBe('#000000');
});

it('still fails loudly when the background path points at a missing file', function () {
    $episode = Episode::factory()->create(['background_path' => 'episodes/gone.png']);

    expect(fn () => app(ThumbnailRenderer::class)->render($episode))
        ->toThrow(MissingBackgroundException::class);
});
```

Ajouter `use App\Rendering\MissingBackgroundException;` en tête du fichier si absent.

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test tests/Feature/Rendering/ThumbnailRendererTest.php`
Expected: FAIL — le premier test lève `MissingBackgroundException` au lieu de produire un PNG.

- [ ] **Step 3: Write minimal implementation**

Dans `app/Rendering/RenderContext.php`, changer la signature et le corps :

```php
    /**
     * No path is a working state: an episode is created empty and filled in
     * later, and its layout must stay judgeable meanwhile. A path pointing at a
     * file that is gone is corruption, and must not be papered over.
     */
    private function backgroundUri(): ?string
    {
        $path = $this->episode->background_path;

        if ($path === null) {
            return null;
        }

        if (! Storage::disk('backgrounds')->exists($path)) {
            throw new MissingBackgroundException(
                "Background image [{$path}] for episode [{$this->episode->id}] is missing from the [backgrounds] disk."
            );
        }

        return 'data:'.Storage::disk('backgrounds')->mimeType($path)
            .';base64,'.base64_encode((string) Storage::disk('backgrounds')->get($path));
    }
```

Dans `resources/views/thumbnails/diagonal.blade.php`, remplacer la balise image :

```blade
    @if ($backgroundUri)
        <img class="thumb__bg" src="{{ $backgroundUri }}" alt="">
    @endif
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `./vendor/bin/sail artisan test --parallel`
Expected: PASS. La suite entière doit passer : modifier la vue change son empreinte, donc le `source_hash` de tous les épisodes, mais aucun test n'affirme une valeur de hash en dur.

- [ ] **Step 5: Commit**

```bash
git add app/Rendering/RenderContext.php resources/views/thumbnails/diagonal.blade.php tests/Feature/Rendering/ThumbnailRendererTest.php
git commit -m "feat(render): treat a missing background as a working state, not a failure"
```

---

### Task 5: Cadrage piloté par variables CSS

Le cadrage doit devenir manipulable de l'extérieur du document. Les trois valeurs sont déjà les seules à intervenir : `object-position`, `transform-origin`, `transform: scale()`.

**Files:**
- Modify: `resources/views/thumbnails/diagonal.blade.php`
- Create: `resources/views/thumbnails/partials/framing.blade.php`
- Modify: `app/Rendering/LayoutRegistry.php` (déclaration `viewDependencies` du layout `diagonal`)
- Test: `tests/Feature/Rendering/FramingTest.php`

**Interfaces:**
- Consumes: la vue de la tâche 4.
- Produces: le document d'aperçu écoute un message `{ type: 'framing', focalX: number, focalY: number, zoom: number }` sur `window`, et met à jour `--focal-x`, `--focal-y`, `--zoom` sur `document.documentElement`.

- [ ] **Step 1: Check the existing framing test still describes the truth**

Run: `./vendor/bin/sail artisan test tests/Feature/Rendering/FramingTest.php`
Expected: PASS. Ces tests comparent des pixels rendus à `backgroundPixel()` ; ils sont la protection contre une régression de cadrage et doivent rester verts sans modification à la fin de la tâche.

- [ ] **Step 2: Move the framing values into CSS variables**

Dans le `<style>` de `resources/views/thumbnails/diagonal.blade.php`, ajouter en tête, après `{!! $fontFaces !!}` :

```blade
    :root {
        --focal-x: {{ $episode->focal_x }}%;
        --focal-y: {{ $episode->focal_y }}%;
        --zoom: {{ $episode->zoom }};
    }
```

et remplacer la règle `.thumb__bg` :

```blade
    .thumb__bg {
        position: absolute; inset: 0;
        width: 100%; height: 100%;
        object-fit: cover;
        object-position: var(--focal-x) var(--focal-y);
        transform: scale(var(--zoom));
        transform-origin: var(--focal-x) var(--focal-y);
    }
```

- [ ] **Step 3: Add the framing listener partial**

`resources/views/thumbnails/partials/framing.blade.php` :

```blade
<script>
(() => {
    const root = document.documentElement;

    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin) {
            return;
        }

        const data = event.data;

        if (!data || data.type !== 'framing') {
            return;
        }

        root.style.setProperty('--focal-x', data.focalX + '%');
        root.style.setProperty('--focal-y', data.focalY + '%');
        root.style.setProperty('--zoom', String(data.zoom));
    });

    const image = document.querySelector('.thumb__bg');

    // The parent owns the pointer, but only this document knows the image's
    // natural size, and the pixels a drag travels map to different percentages
    // depending on how far the image overflows the canvas.
    const publishMetrics = () => {
        window.parent.postMessage({
            type: 'framing-metrics',
            naturalWidth: image ? image.naturalWidth : 0,
            naturalHeight: image ? image.naturalHeight : 0,
            canvasWidth: {{ $layout->width }},
            canvasHeight: {{ $layout->height }},
        }, window.location.origin);
    };

    if (!image) {
        publishMetrics();
    } else if (image.complete) {
        publishMetrics();
    } else {
        image.addEventListener('load', publishMetrics);
    }
})();
</script>
```

- [ ] **Step 4: Include the partial and declare it as a dependency**

Dans `diagonal.blade.php`, juste après `@include('thumbnails.partials.autofit')` :

```blade
@include('thumbnails.partials.framing')
```

Dans `app/Rendering/LayoutRegistry.php`, ajouter `'thumbnails.partials.framing'` à la liste `viewDependencies` du layout `diagonal`, à côté de `thumbnails.partials.autofit`. Sans ça, modifier le partiel ne périmerait aucun rendu.

- [ ] **Step 5: Run the whole suite**

Run: `./vendor/bin/sail artisan test --parallel`
Expected: PASS, `FramingTest` compris et inchangé — la preuve que le passage en variables CSS n'a rien déplacé.

- [ ] **Step 6: Commit**

```bash
git add resources/views/thumbnails app/Rendering/LayoutRegistry.php
git commit -m "feat(render): drive framing through css variables so a preview can move it"
```

---

### Task 6: Route d'aperçu

**Files:**
- Create: `app/Http/Controllers/EpisodePreviewController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Http/EpisodePreviewControllerTest.php` (create)

**Interfaces:**
- Consumes: `RenderContext::for($episode)->html()`.
- Produces: `GET /episodes/{episode}/preview`, nommée `episodes.preview`. Rend le HTML du layout, en 1280×720, autorisé par `EpisodePolicy::view`.

Coût connu et accepté : la vue embarque l'image de fond en data URI, comme au rendu. Un fond de 8 Mo — le maximum autorisé à l'import — donne un document d'environ 11 Mo. C'est un chargement par visite, pas par déplacement, puisque le glissement passe par `postMessage`. Si ça devient pénible, la réponse sera de servir une copie réduite à la taille du canevas, pas de dupliquer la vue.

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('serves the layout html for the owner', function () {
    $series = Series::factory()->create(['title' => 'BLUE PRINCE']);
    $episode = Episode::factory()->for($series)->create(['number' => '13', 'focal_x' => 40, 'focal_y' => 60]);

    $response = $this->actingAs($series->user)->get(route('episodes.preview', $episode));

    $response->assertOk();
    expect($response->getContent())
        ->toContain('--focal-x: 40%')
        ->toContain('--focal-y: 60%')
        ->toContain('BLUE PRINCE');
});

it('serves an episode that has no background yet', function () {
    $episode = Episode::factory()->withoutBackground()->create();

    $this->actingAs($episode->series->user)
        ->get(route('episodes.preview', $episode))
        ->assertOk();
});

it('refuses another user', function () {
    $episode = Episode::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('episodes.preview', $episode))
        ->assertForbidden();
});

it('refuses a guest', function () {
    $episode = Episode::factory()->create();

    $this->get(route('episodes.preview', $episode))->assertRedirect(route('login'));
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test tests/Feature/Http/EpisodePreviewControllerTest.php`
Expected: FAIL — route `episodes.preview` inconnue.

- [ ] **Step 3: Write minimal implementation**

`app/Http/Controllers/EpisodePreviewController.php` :

```php
<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Rendering\RenderContext;
use Illuminate\Http\Response;

class EpisodePreviewController extends Controller
{
    public function show(Episode $episode): Response
    {
        $this->authorize('view', $episode);

        return response(RenderContext::for($episode)->html());
    }
}
```

Dans `routes/web.php`, à l'intérieur du groupe `['auth', 'verified']`, à côté de la route `episodes.background` :

```php
    Route::get('episodes/{episode}/preview', [EpisodePreviewController::class, 'show'])->name('episodes.preview');
```

et l'import correspondant en tête de fichier.

- [ ] **Step 4: Run test to verify it passes**

Run: `./vendor/bin/sail artisan test tests/Feature/Http/EpisodePreviewControllerTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/EpisodePreviewController.php routes/web.php tests/Feature/Http/EpisodePreviewControllerTest.php
git commit -m "feat(episodes): serve the real layout as an authenticated preview"
```

---

### Task 7: Création à l'unité et édition côté serveur

`EpisodeController::store` prend aujourd'hui un lot de fichiers. `store` doit signifier « créer un épisode » ; l'import groupé part dans son propre contrôleur invocable. C'est une reprise ciblée, pas un remaniement : sans elle, deux créations très différentes se disputeraient le même verbe.

**Files:**
- Modify: `app/Http/Controllers/EpisodeController.php`
- Create: `app/Http/Controllers/EpisodeUploadController.php`
- Create: `app/Http/Requests/EpisodeRequest.php`
- Modify: `app/Policies/EpisodePolicy.php`
- Modify: `routes/web.php`
- Modify: `tests/Feature/Http/EpisodeControllerTest.php`

**Interfaces:**
- Consumes: `YoutubeVideoId::parse()`, `VideoMetadata::VARIABLES`, `Series::storageDirectory()`.
- Produces:
  - `POST /series/{series}/episodes` → `episodes.store`, crée un épisode vide et redirige vers son édition.
  - `POST /series/{series}/episodes/upload` → `episodes.upload`, l'import groupé existant.
  - `GET /episodes/{episode}/edit` → `episodes.edit`.
  - `PATCH /episodes/{episode}` → `episodes.update`.
  - `EpisodePolicy::update(User, Episode): bool`.

- [ ] **Step 1: Write the failing test**

À ajouter à `tests/Feature/Http/EpisodeControllerTest.php` :

```php
it('creates one empty episode numbered after the last one', function () {
    $series = Series::factory()->create();
    Episode::factory()->for($series)->create(['number' => '12']);

    $this->actingAs($series->user)
        ->post(route('episodes.store', $series))
        ->assertRedirect();

    $episode = $series->episodes()->orderByDesc('id')->first();

    expect($episode->number)->toBe('13')
        ->and($episode->background_path)->toBeNull();
});

it('updates an episode without touching its render version for metadata alone', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create(['version' => 1]);

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => $episode->focal_x,
        'focal_y' => $episode->focal_y,
        'zoom' => $episode->zoom,
        'video_title' => 'Un titre',
        'youtube_video_id' => 'https://youtu.be/dQw4w9WgXcQ',
    ])->assertRedirect();

    $episode->refresh();

    expect($episode->video_title)->toBe('Un titre')
        ->and($episode->youtube_video_id)->toBe('dQw4w9WgXcQ')
        ->and($episode->version)->toBe(1);
});

it('bumps the version when the framing changes', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->create(['version' => 1, 'focal_x' => 50]);

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 25,
        'focal_y' => $episode->focal_y,
        'zoom' => $episode->zoom,
    ]);

    expect($episode->fresh()->version)->toBe(2);
});

it('replaces the background image', function () {
    Storage::fake('backgrounds');
    $episode = Episode::factory()->withoutBackground()->create();

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 1.0,
        'background' => UploadedFile::fake()->image('new.jpg', 1920, 1080),
    ])->assertRedirect();

    expect($episode->fresh()->background_path)->not->toBeNull();
});

it('rejects a number already taken in the same series', function () {
    $series = Series::factory()->create();
    Episode::factory()->for($series)->create(['number' => '13']);
    $episode = Episode::factory()->for($series)->create(['number' => '14']);

    $this->actingAs($series->user)->patch(route('episodes.update', $episode), [
        'number' => '13',
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 1.0,
    ])->assertSessionHasErrors('number');

    expect($episode->fresh()->number)->toBe('14');
});

it('rejects an unparseable video link', function () {
    $episode = Episode::factory()->create();

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 1.0,
        'youtube_video_id' => 'https://vimeo.com/123',
    ])->assertSessionHasErrors('youtube_video_id');
});

it('keeps the fit signature stable when only the episode number changes', function () {
    $series = Series::factory()->create();
    $first = Episode::factory()->for($series)->create(['number' => '1']);
    $second = Episode::factory()->for($series)->create(['number' => '148']);

    // The number's zone declares no max width, so it cannot overflow and must
    // not enter the signature. Editable numbers must not break that.
    expect(RenderContext::for($first)->fitSignature())
        ->toBe(RenderContext::for($second)->fitSignature());
});

it('rejects a zoom outside its bounds', function () {
    $episode = Episode::factory()->create();

    $this->actingAs($episode->series->user)->patch(route('episodes.update', $episode), [
        'number' => $episode->number,
        'focal_x' => 50,
        'focal_y' => 50,
        'zoom' => 4.5,
    ])->assertSessionHasErrors('zoom');
});

it('refuses to update another user episode', function () {
    $episode = Episode::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('episodes.update', $episode), [
            'number' => '99',
            'focal_x' => 50,
            'focal_y' => 50,
            'zoom' => 1.0,
        ])->assertForbidden();
});
```

Ajouter `use App\Rendering\RenderContext;` aux imports du fichier pour le test de signature.

Dans les tests existants du fichier, remplacer `route('series.episodes.store', $series)` par `route('episodes.upload', $series)`.

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test tests/Feature/Http/EpisodeControllerTest.php`
Expected: FAIL — routes `episodes.store`, `episodes.update` et `episodes.upload` inconnues.

- [ ] **Step 3: Write the form request**

`app/Http/Requests/EpisodeRequest.php` :

```php
<?php

namespace App\Http\Requests;

use App\Support\YoutubeVideoId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EpisodeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $episode = $this->episode();

        return [
            'number' => [
                'required',
                'string',
                'max:8',
                Rule::unique('episodes', 'number')
                    ->where('series_id', $episode->series_id)
                    ->ignore($episode->id),
            ],
            'background' => ['nullable', 'image', 'max:8192'],
            'focal_x' => ['required', 'integer', 'between:0,100'],
            'focal_y' => ['required', 'integer', 'between:0,100'],
            'zoom' => ['required', 'numeric', 'between:1,3'],
            'video_title' => ['nullable', 'string', 'max:100'],
            'video_description' => ['nullable', 'string', 'max:5000'],
            'youtube_video_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{11}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'number.unique' => 'Un épisode porte déjà ce numéro dans cette série.',
            'youtube_video_id.regex' => "Ce lien n'est pas une adresse de vidéo YouTube reconnue.",
        ];
    }

    /**
     * The identifier is extracted before validation so the regex above judges
     * the stored form, and a rejected link reports on the field the user filled.
     */
    protected function prepareForValidation(): void
    {
        $input = $this->input('youtube_video_id');

        if (is_string($input) && trim($input) !== '') {
            $this->merge(['youtube_video_id' => YoutubeVideoId::parse($input) ?? $input]);
        }
    }

    private function episode(): Episode
    {
        $episode = $this->route('episode');

        assert($episode instanceof Episode);

        return $episode;
    }
}
```

avec `use App\Models\Episode;` parmi les imports. Le passage par `episode()` plutôt qu'un `$this->route('episode')` direct est ce qui rend le fichier lisible par PHPStan au niveau 7, où `route()` rend `mixed`.

- [ ] **Step 4: Write the controllers**

`app/Http/Controllers/EpisodeUploadController.php` :

```php
<?php

namespace App\Http\Controllers;

use App\Actions\CreateEpisodesFromUploads;
use App\Http\Requests\StoreEpisodesRequest;
use App\Models\Series;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class EpisodeUploadController extends Controller
{
    public function __invoke(StoreEpisodesRequest $request, Series $series): RedirectResponse
    {
        $this->authorize('update', $series);

        try {
            $episodes = app(CreateEpisodesFromUploads::class)->handle($series, $request->file('backgrounds'));
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors([
                'backgrounds' => 'Une autre importation est en cours sur cette série, réessayez dans un instant.',
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$episodes->count()} épisode(s) ajouté(s).",
        ]);

        return back();
    }
}
```

`app/Http/Controllers/EpisodeController.php`, réécrit en entier :

```php
<?php

namespace App\Http\Controllers;

use App\Actions\CreateEpisodesFromUploads;
use App\Http\Requests\EpisodeRequest;
use App\Models\Episode;
use App\Models\Series;
use App\Support\VideoMetadata;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class EpisodeController extends Controller
{
    public function store(Series $series): RedirectResponse
    {
        $this->authorize('update', $series);

        $episode = app(CreateEpisodesFromUploads::class)->createBlank($series);

        return to_route('episodes.edit', $episode);
    }

    public function edit(Episode $episode): Response
    {
        $this->authorize('update', $episode);

        return Inertia::render('episodes/Form', [
            'episode' => $episode,
            'series' => $episode->series,
            'resolved' => [
                'video_title' => VideoMetadata::title($episode),
                'video_description' => VideoMetadata::description($episode),
            ],
        ]);
    }

    public function update(EpisodeRequest $request, Episode $episode): RedirectResponse
    {
        $this->authorize('update', $episode);

        $attributes = $request->safe()->except('background');

        if ($request->hasFile('background')) {
            $previous = $episode->background_path;
            $attributes['background_path'] = $request->file('background')
                ->store($episode->series->storageDirectory(), 'backgrounds');

            if ($previous !== null) {
                Storage::disk('backgrounds')->delete([$previous, $previous.'.preview.jpg']);
            }
        }

        $episode->update($attributes);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Épisode enregistré.']);

        return to_route('episodes.edit', $episode);
    }

    public function destroy(Episode $episode): RedirectResponse
    {
        $this->authorize('delete', $episode);

        $series = $episode->series;
        $episode->delete();

        return to_route('series.show', $series);
    }
}
```

- [ ] **Step 5: Add the blank creation to the action**

Dans `app/Actions/CreateEpisodesFromUploads.php`, ajouter une méthode publique **avant** `handle()` si l'ordre alphabétique le veut — `createBlank` précède `handle` :

```php
    /**
     * An episode with no image yet. It shares handle()'s numbering, and its
     * retry loop, because two people adding an episode at once collide the same
     * way a double upload does.
     */
    public function createBlank(Series $series): Episode
    {
        $episode = $this->createEpisodes($series, collect([null]))->first();

        assert($episode instanceof Episode);

        return $episode;
    }
```

et rendre `createEpisodes()` tolérante à un chemin nul en changeant sa signature et le corps de la fermeture :

```php
    /**
     * @param  Collection<int, string|null>  $paths
     * @return Collection<int, Episode>
     */
    private function createEpisodes(Series $series, Collection $paths, int $attempt = 1): Collection
    {
        try {
            return DB::transaction(function () use ($series, $paths) {
                $next = ((int) $series->episodes()->lockForUpdate()->max(DB::raw('CAST(number AS INTEGER)'))) + 1;

                return $paths->map(function (?string $path) use ($series, &$next) {
                    $episode = new Episode([
                        'number' => (string) $next++,
                        'background_path' => $path,
                    ]);
                    $episode->series()->associate($series);
                    $episode->save();

                    return $episode;
                });
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($attempt >= self::MAX_ATTEMPTS) {
                throw $exception;
            }

            return $this->createEpisodes($series, $paths, $attempt + 1);
        }
    }
```

- [ ] **Step 6: Add the policy method and the routes**

Dans `app/Policies/EpisodePolicy.php`, ajouter après `delete()` — l'ordre alphabétique place `update` après `delete` et avant `view` :

```php
    public function update(User $user, Episode $episode): bool
    {
        return $this->view($user, $episode);
    }
```

Dans `routes/web.php`, remplacer la ligne `series/{series}/episodes` existante par :

```php
    Route::post('series/{series}/episodes', [EpisodeController::class, 'store'])->name('episodes.store');
    Route::post('series/{series}/episodes/upload', EpisodeUploadController::class)->name('episodes.upload');
    Route::get('episodes/{episode}/edit', [EpisodeController::class, 'edit'])->name('episodes.edit');
    Route::patch('episodes/{episode}', [EpisodeController::class, 'update'])->name('episodes.update');
```

en conservant la route `episodes.destroy` telle quelle et en ajoutant l'import de `EpisodeUploadController`.

- [ ] **Step 7: Run the whole suite**

Run: `./vendor/bin/sail artisan test --parallel`
Expected: PASS. Si un test échoue sur `route('series.episodes.store')`, c'est un appel non renommé à l'étape 1.

- [ ] **Step 8: Commit**

```bash
git add app/Http app/Actions app/Policies routes/web.php tests/Feature/Http/EpisodeControllerTest.php
git commit -m "feat(episodes): create one empty episode and edit it"
```

---

### Task 8: Gabarits sur le formulaire de série

**Files:**
- Modify: `app/Http/Requests/SeriesRequest.php`
- Modify: `resources/js/pages/series/Form.vue`
- Modify: `tests/Feature/Http/SeriesControllerTest.php`

**Interfaces:**
- Consumes: `VideoMetadata::unknownVariables()`, `VideoMetadata::VARIABLES`.
- Produces: `series.video_title_template` et `series.video_description_template` enregistrables, une variable inconnue étant refusée à la validation.

- [ ] **Step 1: Write the failing test**

À ajouter à `tests/Feature/Http/SeriesControllerTest.php` :

```php
it('stores the video metadata templates', function () {
    $series = Series::factory()->create();

    $this->actingAs($series->user)->patch(route('series.update', $series), [
        'name' => $series->name,
        'title' => $series->title,
        'layout_slug' => $series->layout_slug,
        'video_title_template' => 'Blue Prince — Épisode {{ number }}',
        'video_description_template' => 'Épisode {{ number }} de la série.',
    ])->assertRedirect();

    expect($series->fresh()->video_title_template)->toBe('Blue Prince — Épisode {{ number }}');
});

it('rejects a template naming a variable that does not exist', function () {
    $series = Series::factory()->create();

    $this->actingAs($series->user)->patch(route('series.update', $series), [
        'name' => $series->name,
        'title' => $series->title,
        'layout_slug' => $series->layout_slug,
        'video_title_template' => 'Saison {{ saison }} épisode {{ number }}',
    ])->assertSessionHasErrors('video_title_template');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `./vendor/bin/sail artisan test tests/Feature/Http/SeriesControllerTest.php`
Expected: FAIL — le gabarit n'est pas enregistré, et la variable inconnue passe.

- [ ] **Step 3: Write minimal implementation**

Dans `app/Http/Requests/SeriesRequest.php`, ajouter aux règles :

```php
            'video_title_template' => ['nullable', 'string', 'max:100', new KnownTemplateVariables],
            'video_description_template' => ['nullable', 'string', 'max:5000', new KnownTemplateVariables],
```

Créer `app/Rules/KnownTemplateVariables.php` :

```php
<?php

namespace App\Rules;

use App\Support\VideoMetadata;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An unknown variable is caught here rather than silently interpolated to an
 * empty string, which would only surface as a wrong title on YouTube.
 */
class KnownTemplateVariables implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $unknown = VideoMetadata::unknownVariables($value);

        if ($unknown !== []) {
            $fail(sprintf(
                'Variable(s) inconnue(s) : %s. Disponible(s) : %s.',
                implode(', ', $unknown),
                implode(', ', VideoMetadata::VARIABLES),
            ));
        }
    }
}
```

et l'import `use App\Rules\KnownTemplateVariables;` dans le form request. Le type de retour de `rules()` devenant hétérogène, remplacer son annotation par `/** @return array<string, mixed> */`.

- [ ] **Step 4: Add the two fields to the series form**

Dans `resources/js/pages/series/Form.vue`, ajouter au `useForm` initial `video_title_template` et `video_description_template`, initialisés depuis `props.series` ou `''`.

Vue interpole les moustaches jusque dans les attributs statiques : un `placeholder="… {{ number }}"` écrit tel quel serait évalué comme une expression et casserait le rendu. Le gabarit d'exemple passe donc par une constante liée, déclarée dans le `<script setup>` :

```ts
const titlePlaceholder = 'Blue Prince — Épisode {{ number }}';
```

Ajouter après le bloc des rôles de police :

```vue
            <div class="grid gap-2">
                <Label for="video_title_template">Titre de la vidéo</Label>
                <Input
                    id="video_title_template"
                    v-model="form.video_title_template"
                    :placeholder="titlePlaceholder"
                />
                <p class="text-sm text-muted-foreground">
                    Variable disponible : <code>{{ '{{ number }}' }}</code>
                </p>
                <InputError :message="form.errors.video_title_template" />
            </div>

            <div class="grid gap-2">
                <Label for="video_description_template">Description de la vidéo</Label>
                <Textarea
                    id="video_description_template"
                    v-model="form.video_description_template"
                    rows="4"
                />
                <InputError :message="form.errors.video_description_template" />
            </div>
```

Le composant `Textarea` n'existe pas encore dans `resources/js/components/ui`. L'ajouter :

Run: `./vendor/bin/sail npx shadcn-vue@latest add textarea`

- [ ] **Step 5: Run tests and checks**

Run: `./vendor/bin/sail artisan test --parallel && ./vendor/bin/sail npm run types:check`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Requests/SeriesRequest.php app/Rules \
  resources/js/pages/series/Form.vue resources/js/components/ui/textarea \
  tests/Feature/Http/SeriesControllerTest.php
git commit -m "feat(series): carry video title and description templates"
```

---

### Task 9: Écran d'édition d'un épisode

**Files:**
- Create: `resources/js/pages/episodes/Form.vue`
- Create: `resources/js/components/FramingEditor.vue`
- Modify: `resources/js/pages/series/Show.vue`
- Modify: `resources/js/types/series.ts`

**Interfaces:**
- Consumes: `episodes.edit`, `episodes.update`, `episodes.store`, `episodes.upload`, `episodes.preview`.
- Produces: `FramingEditor` — props `episodeId: number`, `focalX: number`, `focalY: number`, `zoom: number` ; émet `update:focalX`, `update:focalY`, `update:zoom`.

- [ ] **Step 1: Build the framing editor**

`resources/js/components/FramingEditor.vue` :

```vue
<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { preview } from '@/routes/episodes';

const props = defineProps<{
    episodeId: number;
    focalX: number;
    focalY: number;
    zoom: number;
}>();

const emit = defineEmits<{
    'update:focalX': [value: number];
    'update:focalY': [value: number];
    'update:zoom': [value: number];
}>();

const frame = ref<HTMLIFrameElement | null>(null);
const shell = ref<HTMLDivElement | null>(null);
const scale = ref(1);
const metrics = ref({ naturalWidth: 0, naturalHeight: 0, canvasWidth: 1280, canvasHeight: 720 });
const dragging = ref(false);

const src = computed(() => preview(props.episodeId).url);

// How many canvas pixels the image overflows on each axis. A drag across the
// whole overflow moves the focal point across its whole range; with no overflow
// the axis cannot move at all.
const overflow = computed(() => {
    const { naturalWidth, naturalHeight, canvasWidth, canvasHeight } = metrics.value;

    if (!naturalWidth || !naturalHeight) {
        return { x: 0, y: 0 };
    }

    const cover = Math.max(canvasWidth / naturalWidth, canvasHeight / naturalHeight) * props.zoom;

    return {
        x: Math.max(0, naturalWidth * cover - canvasWidth),
        y: Math.max(0, naturalHeight * cover - canvasHeight),
    };
});

function push(): void {
    frame.value?.contentWindow?.postMessage(
        { type: 'framing', focalX: props.focalX, focalY: props.focalY, zoom: props.zoom },
        window.location.origin,
    );
}

function onMessage(event: MessageEvent): void {
    if (event.origin !== window.location.origin || event.data?.type !== 'framing-metrics') {
        return;
    }

    metrics.value = event.data;
    push();
}

function onPointerDown(event: PointerEvent): void {
    dragging.value = true;
    (event.target as HTMLElement).setPointerCapture(event.pointerId);
}

function onPointerMove(event: PointerEvent): void {
    if (!dragging.value) {
        return;
    }

    const { x, y } = overflow.value;
    const canvasDx = event.movementX / scale.value;
    const canvasDy = event.movementY / scale.value;

    if (x > 0) {
        emit('update:focalX', clamp(props.focalX - (canvasDx / x) * 100));
    }

    if (y > 0) {
        emit('update:focalY', clamp(props.focalY - (canvasDy / y) * 100));
    }

    push();
}

function onPointerUp(event: PointerEvent): void {
    dragging.value = false;
    (event.target as HTMLElement).releasePointerCapture(event.pointerId);
}

function clamp(value: number): number {
    return Math.min(100, Math.max(0, Math.round(value)));
}

function fit(): void {
    if (shell.value) {
        scale.value = shell.value.clientWidth / metrics.value.canvasWidth;
    }
}

onMounted(() => {
    window.addEventListener('message', onMessage);
    window.addEventListener('resize', fit);
    fit();
});

onBeforeUnmount(() => {
    window.removeEventListener('message', onMessage);
    window.removeEventListener('resize', fit);
});

defineExpose({ push });
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            ref="shell"
            class="relative w-full overflow-hidden rounded-xl border bg-muted"
            :style="{ height: `${metrics.canvasHeight * scale}px` }"
        >
            <iframe
                ref="frame"
                :src="src"
                class="pointer-events-none absolute top-0 left-0 origin-top-left border-0"
                :style="{
                    width: `${metrics.canvasWidth}px`,
                    height: `${metrics.canvasHeight}px`,
                    transform: `scale(${scale})`,
                }"
                title="Aperçu de la miniature"
            />
            <div
                class="absolute inset-0 cursor-grab active:cursor-grabbing"
                @pointerdown="onPointerDown"
                @pointermove="onPointerMove"
                @pointerup="onPointerUp"
                @pointercancel="onPointerUp"
            />
        </div>

        <label class="flex items-center gap-3 text-sm">
            <span class="w-12 text-muted-foreground">Zoom</span>
            <input
                type="range"
                min="1"
                max="3"
                step="0.01"
                class="flex-1"
                :value="zoom"
                @input="
                    emit('update:zoom', Number(($event.target as HTMLInputElement).value));
                    push();
                "
            />
            <span class="w-12 text-right tabular-nums">{{ zoom.toFixed(2) }}</span>
        </label>
    </div>
</template>
```

- [ ] **Step 2: Build the episode form page**

`resources/js/pages/episodes/Form.vue` : une page à deux colonnes sur `lg`. À gauche le `FramingEditor` lié à `form.focal_x`, `form.focal_y`, `form.zoom`. À droite, dans l'ordre : `number` (Input), `background` (input file, avec la mention « laisser vide pour conserver l'image actuelle »), `video_title` et `video_description` (avec le résultat du gabarit en `placeholder`, depuis la prop `resolved`), `youtube_video_id` (Input acceptant une URL, avec un lien « Ouvrir dans YouTube » quand la valeur enregistrée n'est pas nulle). Un bouton « Enregistrer » et un lien « Retour à la série ».

Le formulaire poste en `PATCH` via `router.post(update(episode).url, { ...form, _method: 'patch' }, { forceFormData: true })` — l'envoi d'un fichier impose le multipart, que `PATCH` ne transporte pas.

```ts
defineOptions({
    layout: {
        breadcrumbs: [],
    },
});
```

Renseigner le fil d'Ariane avec la série puis l'épisode, sur le modèle de `series/Show.vue`.

- [ ] **Step 3: Wire the series page**

Dans `resources/js/pages/series/Show.vue`, remplacer l'import `store as storeEpisodes` par les deux nouvelles routes, ajouter le bouton de création vide à côté d'« Importer », et rendre chaque ligne cliquable :

```ts
import { edit as editEpisode, store as storeEpisode, upload } from '@/routes/episodes';

function addEpisode(): void {
    router.post(storeEpisode(props.series).url);
}
```

Le formulaire d'import poste désormais sur `upload(props.series).url`.

```vue
                    <Button variant="secondary" @click="addEpisode">
                        Ajouter un épisode
                    </Button>
```

et sur chaque ligne d'épisode, autour du bloc numéro + vignette :

```vue
                        <Link :href="editEpisode(episode)" class="flex flex-1 items-center gap-4">
```

Le bouton « Supprimer » de la ligne doit rester en dehors de ce `Link`, sinon un clic dessus déclencherait aussi la navigation.

- [ ] **Step 4: Check the screens by hand**

Run: `./vendor/bin/sail up -d && ./vendor/bin/sail npm run dev`

Vérifier, dans cet ordre : créer un épisode vide depuis une série ; l'aperçu s'affiche sans image ; déposer une image, la faire glisser, voir la miniature suivre ; régler le zoom ; enregistrer ; revenir et constater que le cadrage est conservé ; générer et constater que la miniature correspond à l'aperçu.

Refaire le glissement avec **une image portrait** — `tests/Fixtures/backgrounds/grid-tall.png` en fournit une. Sur une image portrait à zoom 1, l'axe horizontal ne déborde pas : le glissement latéral ne doit rien faire, et le vertical doit fonctionner. C'est le cas que la formule d'`overflow` traite et qu'un essai en paysage seul ne révèle jamais.

- [ ] **Step 5: Run the checks**

Run: `./vendor/bin/sail npm run types:check && ./vendor/bin/sail npm run lint:check && ./vendor/bin/sail npm run format`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add resources/js/pages/episodes resources/js/components/FramingEditor.vue \
  resources/js/pages/series/Show.vue resources/js/types/series.ts
git commit -m "feat(ui): edit an episode and frame its image on a live preview"
```

---

### Task 10: Retrait du ZIP de série

**Files:**
- Modify: `app/Http/Controllers/RenderDownloadController.php`
- Modify: `routes/web.php`
- Modify: `resources/js/pages/series/Show.vue`
- Modify: `tests/Feature/Http/RenderDownloadControllerTest.php`

**Interfaces:**
- Consumes: rien.
- Produces: `renders.download` reste ; `series.renders.download` disparaît.

- [ ] **Step 1: Delete the tests that describe the ZIP**

Retirer de `tests/Feature/Http/RenderDownloadControllerTest.php` tous les tests portant sur `series.renders.download` et le manifeste. Conserver ceux du téléchargement à l'unité, y compris ceux qui vérifient le refus pour un autre utilisateur et pour un rendu non téléchargeable.

- [ ] **Step 2: Delete the code**

Dans `app/Http/Controllers/RenderDownloadController.php`, supprimer `series()`, `exclusionReason()`, `manifest()`, et les imports devenus inutiles : `ZipArchive`, `Series`, `Str`, `BinaryFileResponse`, `Episode`.

Dans `routes/web.php`, supprimer la ligne `series/{series}/renders/download`.

Dans `resources/js/pages/series/Show.vue`, supprimer le lien de téléchargement du ZIP et l'import `downloadSeriesRenders`.

- [ ] **Step 3: Run the whole suite and the checks**

Run: `./vendor/bin/sail artisan test --parallel && ./vendor/bin/sail npm run types:check && ./vendor/bin/sail ./vendor/bin/phpstan analyse`
Expected: PASS. PHPStan doit être vert : c'est lui qui attrapera un import resté en place ou une référence de route oubliée.

- [ ] **Step 4: Commit**

```bash
git add app/Http/Controllers/RenderDownloadController.php routes/web.php \
  resources/js/pages/series/Show.vue tests/Feature/Http/RenderDownloadControllerTest.php
git commit -m "feat(renders): drop the series zip export in favour of per-episode download"
```

---

## Après le plan

Une fois les dix tâches passées, la première régénération périmera **tous** les rendus existants : les tâches 4 et 5 modifient `diagonal.blade.php`, donc son empreinte, donc le `source_hash` de chaque épisode. C'est le fonctionnement voulu de la régénération sélective, mais il vaut mieux le savoir avant de le constater sur une série de vingt épisodes.
