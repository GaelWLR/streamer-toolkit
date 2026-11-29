<?php

namespace App\Support;

use App\Models\Episode;
use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The episode list shows every background in a 112x64 box. Streaming the raw
 * upload there costs one authenticated request and up to 8 MB per episode per
 * page load. This caches a downscaled JPEG beside the original, keeping the
 * source aspect ratio so the CSS object-fit crop is pixel-identical.
 */
class BackgroundPreview
{
    public const MIN_HEIGHT = 128;

    public const MIN_WIDTH = 224;

    private const QUALITY = 75;

    public function generate(Episode $episode): string
    {
        $path = self::pathFor($episode);
        $disk = Storage::disk('backgrounds');

        if (! $disk->exists($path)) {
            $disk->put($path, $this->encode((string) $disk->get((string) $episode->background_path)));
        }

        return $path;
    }

    public static function pathFor(Episode $episode): string
    {
        return $episode->background_path.'.preview.jpg';
    }

    private function encode(string $source): string
    {
        $image = @imagecreatefromstring($source);

        if ($image === false) {
            throw new RuntimeException('The episode background could not be decoded as an image.');
        }

        $preview = $this->downscale($image);

        ob_start();
        imagejpeg($preview, null, self::QUALITY);
        $bytes = (string) ob_get_clean();

        if ($preview !== $image) {
            imagedestroy($preview);
        }

        imagedestroy($image);

        return $bytes;
    }

    private function downscale(GdImage $image): GdImage
    {
        $ratio = max(self::MIN_WIDTH / imagesx($image), self::MIN_HEIGHT / imagesy($image));

        if ($ratio >= 1.0) {
            return $image;
        }

        $preview = imagescale(
            $image,
            (int) ceil(imagesx($image) * $ratio),
            (int) ceil(imagesy($image) * $ratio),
        );

        if ($preview === false) {
            throw new RuntimeException('The episode background could not be downscaled.');
        }

        return $preview;
    }
}
