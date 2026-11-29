<?php

namespace Database\Factories;

use App\Enums\Niveau;
use App\Enums\StatutProgramme;
use App\Models\AnneeUniversitaire;
use App\Models\Programme;
use App\Models\Specialite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Données de TEST uniquement. Par défaut : programme valide rattaché à une spécialité et une année de test.
 *
 * @extends Factory<Programme>
 */
class ProgrammeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'specialite_id' => Specialite::factory(),
            'annee_universitaire_id' => AnneeUniversitaire::factory(),
            'niveau' => Niveau::L1,
            'statut' => StatutProgramme::Valide,
        ];
    }

    public function niveau(Niveau $niveau): static
    {
        return $this->state(fn (): array => ['niveau' => $niveau]);
    }

    public function brouillon(): static
    {
        return $this->state(fn (): array => [
            'specialite_id' => null,
            'annee_universitaire_id' => null,
            'statut' => StatutProgramme::Brouillon,
        ]);
    }
}
