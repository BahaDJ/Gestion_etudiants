<?php

namespace Database\Factories;

use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\ProgrammeMatiere;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Données de TEST uniquement.
 *
 * @extends Factory<AffectationEnseignant>
 */
class AffectationEnseignantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'programme_matiere_id' => ProgrammeMatiere::factory(),
            'enseignant_id' => Enseignant::factory(),
            'date_debut' => '2100-09-01',
            'date_fin' => null,
        ];
    }
}
