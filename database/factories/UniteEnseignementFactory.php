<?php

namespace Database\Factories;

use App\Models\Programme;
use App\Models\UniteEnseignement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Données de TEST uniquement. Le semestre par défaut (1) est compatible avec le niveau L1 par défaut
 * de ProgrammeFactory ; il doit être fourni explicitement pour L2 ou L3.
 *
 * @extends Factory<UniteEnseignement>
 */
class UniteEnseignementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'programme_id' => Programme::factory(),
            'code' => 'UE'.$this->faker->unique()->numerify('####'),
            'intitule' => 'Unité de test '.$this->faker->unique()->numerify('####'),
            'semestre' => 1,
            'credits' => 6,
            'coefficient' => 3,
            'optionnelle' => false,
        ];
    }
}
