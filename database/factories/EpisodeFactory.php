<?php

namespace Database\Factories;

use App\Models\Episode;
use App\Models\Series;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * @extends Factory<Episode>
 */
class EpisodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'series_id' => Series::factory(),
            'number' => (string) fake()->unique()->numberBetween(1, 999),
            'background_path' => self::storedBackground('grid-tall.png'),
            'focal_x' => 50,
            'focal_y' => 50,
            'zoom' => 1.0,
            'version' => 1,
        ];
    }

    public function framedWith(string $fixture, int $focalX, int $focalY, float $zoom): self
    {
        return $this->state(fn () => [
            'background_path' => self::storedBackground($fixture),
            'focal_x' => $focalX,
            'focal_y' => $focalY,
            'zoom' => $zoom,
        ]);
    }

    public function withoutBackground(): self
    {
        return $this->state(fn () => ['background_path' => null]);
    }

    private static function storedBackground(string $fixture): string
    {
        $path = 'episodes/'.$fixture;

        if (! Storage::disk('backgrounds')->exists($path)) {
            Storage::disk('backgrounds')->put($path, File::get(base_path('tests/Fixtures/backgrounds/'.$fixture)));
        }

        return $path;
    }
}
