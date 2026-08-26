<?php

namespace Database\Factories;

use App\Models\Episode;
use App\Models\Render;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Render>
 */
class RenderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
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
