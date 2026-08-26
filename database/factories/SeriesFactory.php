<?php

namespace Database\Factories;

use App\Models\Series;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Series>
 */
class SeriesFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'title' => Str::upper(rtrim(fake()->sentence(3), '.')),
            'layout_slug' => 'diagonal',
            'color_roles' => [
                'primary' => fake()->safeHexColor(),
                'accent' => '#FF9D5C',
                'outline' => '#000000',
                'text' => '#FFFFFF',
            ],
            'font_roles' => [
                'display' => 'anton',
                'label' => 'anton',
            ],
            'version' => 1,
        ];
    }
}
