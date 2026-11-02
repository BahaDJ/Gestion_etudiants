<?php

namespace Database\Factories;

use App\Models\Classe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Classe>
 */
class ClasseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'CL'.$this->faker->unique()->numerify('####');

        return [
            'code' => $code,
            'nom' => 'Classe '.$code,
            'actif' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['actif' => false]);
    }
}
