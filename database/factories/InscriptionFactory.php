<?php

namespace Database\Factories;

use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Inscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inscription>
 */
class InscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'etudiant_id' => Etudiant::factory(),
            'annee_universitaire_id' => AnneeUniversitaire::factory(),
            'classe_id' => Classe::factory(),
            'programme_id' => null,
            'date_debut' => now()->toDateString(),
            'date_fin' => null,
            'statut' => StatutInscription::Active,
        ];
    }
}
