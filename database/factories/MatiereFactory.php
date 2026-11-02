<?php

namespace Database\Factories;

use App\Models\Enseignant;
use App\Models\Matiere;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Matiere>
 */
class MatiereFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'intitule' => 'Matière '.$this->faker->unique()->numerify('######'),
            'coefficient' => $this->faker->randomElement([1, 1.5, 2, 2.5, 3]),
            'enseignant_id' => Enseignant::factory(),
        ];
    }
}
