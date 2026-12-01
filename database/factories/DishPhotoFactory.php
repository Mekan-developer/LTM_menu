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
        return [
            'dish_id' => Dish::factory(),
            'path' => 'dishes/'.fake()->unique()->uuid().'.webp',
            'sort' => 0,
        ];
    }
}
