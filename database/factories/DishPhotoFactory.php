<?php

namespace Database\Factories;

use App\Models\Dish;
use App\Models\DishPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DishPhoto> */
class DishPhotoFactory extends Factory
{
    public function definition(): array
    {
        $base = 'dishes/'.fake()->unique()->uuid();

        return [
            'dish_id' => Dish::factory(),
            'path' => "{$base}.webp",
            'thumb_path' => "{$base}-thumb.webp",
            'sort' => 0,
        ];
    }

    /** Фото, загруженное до появления превью 400×400. */
    public function withoutThumb(): static
    {
        return $this->state(['thumb_path' => null]);
    }
}
