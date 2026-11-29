<?php

use App\Models\Episode;
use App\Models\Series;
use App\Rendering\LayoutManifest;
use App\Rendering\LayoutRegistry;
use App\Rendering\RenderContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Columns that describe the row rather than the picture, and so can never take
 * part in the render: the key, the owning keys, the counter fed by the very
 * lists under test, and the timestamps.
 */
const STRUCTURAL_COLUMNS = ['id', 'series_id', 'user_id', 'version', 'created_at', 'updated_at'];

/**
 * A value different from the factory's for every paintable column. Adding a
 * column to either table without adding it here fails the coverage test below,
 * which is the point: the author is then forced to say whether the render
 * depends on it.
 *
 * `font_roles` is mutated to a key no font catalogue entry answers, because the
 * catalogue ships a single family: an invalid key is the only way left to prove
 * the render pipeline reads the column at all.
 */
function renderMutations(): array
{
    return [
        'episodes' => [
            'number' => '997',
            'background_path' => 'render-attributes/other.png',
            'focal_x' => 11,
            'focal_y' => 89,
            'zoom' => 2.5,
            'video_title' => 'Un titre de vidéo',
            'video_description' => 'Une description de vidéo',
            'youtube_video_id' => 'dQw4w9WgXcQ',
        ],
        'series' => [
            'name' => 'Un autre nom d’administration',
            'title' => 'UN AUTRE TITRE',
            'layout_slug' => 'wide',
            'color_roles' => [
                'primary' => '#123456',
                'accent' => '#654321',
                'outline' => '#0F0F0F',
                'text' => '#F0F0F0',
            ],
            'font_roles' => ['display' => 'no-such-font', 'label' => 'no-such-font'],
            'video_title_template' => 'Gabarit de titre {{ number }}',
            'video_description_template' => 'Gabarit de description {{ number }}',
        ],
    ];
}

/**
 * What the render produces, failures included: reading an unusable value counts
 * as depending on the column just as much as painting a usable one.
 *
 * The embedded font bytes are replaced by a fixed token first. RenderBatchTest
 * writes to the real, shared font file in place and restores it, and under
 * `--parallel` that window can overlap a render here — which would make an
 * innocent column look as if it changed the picture. No detection is lost:
 * `font_roles` is caught by the exception FontCatalog::get() throws on an
 * unknown key, never by the glyph bytes.
 */
function renderOutcome(Episode $episode): string
{
    try {
        return (string) preg_replace(
            '/data:font\/[^\'"\)]+/',
            'data:font/neutralised',
            RenderContext::for($episode)->html()
        );
    } catch (Throwable $exception) {
        return 'threw: '.$exception::class;
    }
}

function withMutatedColumn(Model $model, string $column, mixed $value, Closure $callback): string
{
    $original = $model->getAttribute($column);
    $model->setAttribute($column, $value);

    try {
        return $callback();
    } finally {
        $model->setAttribute($column, $original);
    }
}

it('declares a mutation for every column of the rendered tables', function () {
    $mutations = renderMutations();

    foreach (['episodes', 'series'] as $table) {
        $columns = array_values(array_diff(Schema::getColumnListing($table), STRUCTURAL_COLUMNS));

        sort($columns);
        $declared = array_keys($mutations[$table]);
        sort($declared);

        expect($declared)->toBe($columns, "renderMutations() must cover every column of [{$table}].");
    }
});

it('bumps the render version for exactly the columns the layout consumes', function () {
    Storage::fake('backgrounds');

    $diagonal = LayoutRegistry::default()->get('diagonal');

    app()->instance(LayoutRegistry::class, new LayoutRegistry([
        'diagonal' => $diagonal,
        'wide' => new LayoutManifest(
            slug: 'wide',
            version: $diagonal->version,
            width: 1920,
            height: 1080,
            textBoxes: $diagonal->textBoxes,
            colorRoles: $diagonal->colorRoles,
            fontRoles: $diagonal->fontRoles,
            view: $diagonal->view,
            viewDependencies: $diagonal->viewDependencies,
        ),
    ]));

    $series = Series::factory()->create();
    $episode = Episode::factory()->for($series)->create();
    $episode->setRelation('series', $series);

    Storage::disk('backgrounds')->put(
        'render-attributes/other.png',
        File::get(base_path('tests/Fixtures/backgrounds/grid-wide.png'))
    );

    $baseline = renderOutcome($episode);

    $models = ['episodes' => $episode, 'series' => $series];
    $declared = ['episodes' => Episode::RENDER_ATTRIBUTES, 'series' => Series::RENDER_ATTRIBUTES];

    foreach (renderMutations() as $table => $mutations) {
        foreach ($mutations as $column => $value) {
            $changed = withMutatedColumn(
                $models[$table],
                $column,
                $value,
                fn () => renderOutcome($episode)
            ) !== $baseline;

            expect($changed)->toBe(
                in_array($column, $declared[$table], true),
                $changed
                    ? "[{$table}.{$column}] changes the render but is missing from RENDER_ATTRIBUTES."
                    : "[{$table}.{$column}] is listed in RENDER_ATTRIBUTES but changes nothing in the render."
            );
        }
    }
});
