<?php

namespace Database\Factories;

use App\Models\AnneeUniversitaire;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Données de TEST uniquement (années fictives, ex. « 2101-2102 »).
 *
 * @extends Factory<AnneeUniversitaire>
 */
class AnneeUniversitaireFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $debut = $this->faker->unique()->numberBetween(2100, 2999);

        return [
            'libelle' => $debut.'-'.($debut + 1),
            'date_debut' => $debut.'-09-01',
            'date_fin' => ($debut + 1).'-08-31',
            'actif' => true,
        ];
    }
}
