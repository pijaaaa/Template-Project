<?php

namespace Database\Factories;

use App\Models\Menu;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Menu>
 */
class MenuFactory extends Factory
{
    public function definition(): array
    {
        $key = 'menu-'.fake()->unique()->numerify('######');

        return ['key' => $key, 'name' => ucfirst($key), 'icon' => 'circle'];
    }
}
