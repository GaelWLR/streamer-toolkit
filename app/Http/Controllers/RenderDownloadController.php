<?php

namespace App\Http\Controllers;

use App\Models\Render;
use App\Models\Series;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class RenderDownloadController extends Controller
{
    public function show(Render $render): StreamedResponse
    {
        $this->authorize('view', $render->episode);

        abort_unless($this->isDownloadable($render), 404);

        return Storage::disk('renders')->download($render->output_path, "episode-{$render->episode->number}.png");
    }

    public function series(Series $series): BinaryFileResponse
    {
        $this->authorize('view', $series);

        $series->loadMissing('episodes.renders');

        $zipPath = tempnam(sys_get_temp_dir(), 'renders-');

        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);

        foreach ($series->episodes as $episode) {
            $render = $this->latestDownloadableRender($episode->renders);

            if (! $render) {
                continue;
            }

            $zip->addFile(Storage::disk('renders')->path($render->output_path), "episode-{$episode->number}.png");
        }

        $hasRenders = $zip->numFiles > 0;
        $zip->close();

        abort_unless($hasRenders, 404);

        return response()->download($zipPath, Str::slug($series->name).'.zip')->deleteFileAfterSend();
    }

    private function isDownloadable(?Render $render): bool
    {
        return $render
            && $render->status === 'done'
            && $render->output_path
            && Storage::disk('renders')->exists($render->output_path);
    }

    /** @param  Collection<int, Render>  $renders */
    private function latestDownloadableRender(Collection $renders): ?Render
    {
        return $renders
            ->sortByDesc('id')
            ->first(fn (Render $render) => $this->isDownloadable($render));
    }
}
