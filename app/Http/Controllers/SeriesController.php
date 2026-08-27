<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSeriesRequest;
use App\Http\Requests\UpdateSeriesRequest;
use App\Models\Episode;
use App\Models\Series;
use App\Rendering\FontCatalog;
use App\Rendering\LayoutRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SeriesController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Series::class, 'series');
    }

    public function index(): Response
    {
        return Inertia::render('series/Index', [
            'series' => Series::visibleTo(request()->user())
                ->withCount('episodes')
                ->latest()
                ->get(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('series/Form', $this->formOptions());
    }

    public function store(StoreSeriesRequest $request): RedirectResponse
    {
        $series = new Series($request->validated());
        $series->user_id = $request->user()->id;
        $series->save();

        return to_route('series.show', $series);
    }

    public function show(Series $series): Response
    {
        return Inertia::render('series/Show', [
            'series' => $series,
            'episodes' => $series->episodes()
                ->orderBy('number')
                ->get()
                ->map(fn (Episode $episode) => [
                    'id' => $episode->id,
                    'number' => $episode->number,
                    'background_url' => $this->backgroundDataUri($episode),
                ]),
        ]);
    }

    public function edit(Series $series): Response
    {
        return Inertia::render('series/Form', [...$this->formOptions(), 'series' => $series]);
    }

    public function update(UpdateSeriesRequest $request, Series $series): RedirectResponse
    {
        $series->update($request->validated());

        return to_route('series.show', $series);
    }

    public function destroy(Series $series): RedirectResponse
    {
        $series->delete();

        return to_route('series.index');
    }

    private function backgroundDataUri(Episode $episode): ?string
    {
        if (! $episode->background_path || ! Storage::disk('backgrounds')->exists($episode->background_path)) {
            return null;
        }

        return 'data:'.Storage::disk('backgrounds')->mimeType($episode->background_path)
            .';base64,'.base64_encode((string) Storage::disk('backgrounds')->get($episode->background_path));
    }

    private function formOptions(): array
    {
        return [
            'layouts' => collect(app(LayoutRegistry::class)->all())
                ->map(fn ($layout) => [
                    'slug' => $layout->slug,
                    'width' => $layout->width,
                    'height' => $layout->height,
                    'colorRoles' => $layout->colorRoles,
                    'fontRoles' => $layout->fontRoles,
                ])->values(),
            'fonts' => collect(FontCatalog::all())
                ->map(fn ($font, $key) => ['key' => $key, 'name' => $font['name']])
                ->values(),
        ];
    }
}
