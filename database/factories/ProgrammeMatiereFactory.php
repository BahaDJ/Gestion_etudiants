<?php

namespace Database\Factories;

use App\Models\Matiere;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Données de TEST uniquement. Aucune règle d'évaluation par défaut : evaluation_statut = « absent ».
 *
 * @extends Factory<ProgrammeMatiere>
 */
class ProgrammeMatiereFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unite_enseignement_id' => UniteEnseignement::factory(),
            'matiere_id' => Matiere::factory()->sansDonneesHistoriques(),
            'ordre' => $this->faker->unique()->numberBetween(1, 9000),
            'heures_cours' => 21,
            'heures_td' => 10.5,
            'heures_tp' => null,
            'credits' => 3,
            'coefficient' => 1.5,
        ];
    }
}
