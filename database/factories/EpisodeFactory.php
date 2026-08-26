<?php

namespace Database\Factories;

use App\Models\Episode;
use App\Models\Series;
use Illuminate\Database\Eloquent\Factories\Factory;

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
            'background_path' => 'episodes/'.fake()->uuid().'.jpg',
            'focal_x' => fake()->numberBetween(0, 100),
            'focal_y' => fake()->numberBetween(0, 100),
            'zoom' => fake()->randomFloat(2, 1, 2),
            'version' => 1,
        ];
    }
}
