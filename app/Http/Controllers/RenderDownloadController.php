<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Models\Render;
use App\Models\Series;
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

        abort_unless($render->isDownloadable(), 404);

        return Storage::disk('renders')->download($render->output_path, "episode-{$render->episode->number}.png");
    }

    public function series(Series $series): BinaryFileResponse
    {
        $this->authorize('view', $series);

        $zipPath = tempnam(sys_get_temp_dir(), 'renders-');

        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);

        $includedCount = 0;
        $excluded = [];

        foreach ($series->episodesWithContext() as $episode) {
            $render = $episode->currentRender();

            if ($render?->isDownloadable()) {
                $zip->addFile(Storage::disk('renders')->path((string) $render->output_path), "episode-{$episode->number}.png");
                $includedCount++;

                continue;
            }

            $excluded[] = "Épisode {$episode->number} : {$this->exclusionReason($episode, $render)}.";
        }

        if ($includedCount === 0) {
            $zip->close();
            @unlink($zipPath);
            abort(404);
        }

        if ($excluded !== []) {
            $zip->addFromString('manifest.txt', $this->manifest($excluded));
        }

        $zip->close();

        return response()->download($zipPath, Str::slug($series->name).'.zip')->deleteFileAfterSend();
    }

    private function exclusionReason(Episode $episode, ?Render $render): string
    {
        if (! $render) {
            return $episode->renders->isEmpty()
                ? "aucune miniature n'a encore été générée"
                : 'la miniature actuelle est obsolète et doit être régénérée';
        }

        return match (true) {
            $render->hasStalled() => "le rendu ne s'est jamais terminé, relancez la génération",
            $render->status === 'pending' => 'une régénération est en cours',
            $render->status === 'failed' => 'le dernier rendu a échoué'.($render->error ? " ({$render->error})" : ''),
            default => 'le fichier rendu est introuvable sur le disque',
        };
    }

    /** @param  array<int, string>  $excluded */
    private function manifest(array $excluded): string
    {
        return implode(PHP_EOL, [
            'Miniatures non incluses dans cet export :',
            '',
            ...$excluded,
        ]).PHP_EOL;
    }
}
