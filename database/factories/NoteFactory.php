<?php

namespace Database\Factories;

use App\Enums\TypeNote;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\ProgrammeMatiere;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'etudiant_id' => Etudiant::factory(),
            'matiere_id' => Matiere::factory(),
            'valeur' => $this->faker->randomFloat(2, 0, 20),
            'type' => $this->faker->randomElement(TypeNote::cases()),
        ];
    }

    /**
     * Note rattachée à une configuration de matière (la matière historique est celle de la configuration).
     */
    public function pourProgrammeMatiere(ProgrammeMatiere $programmeMatiere): static
    {
        return $this->state(fn (): array => [
            'programme_matiere_id' => $programmeMatiere->id,
            'matiere_id' => $programmeMatiere->matiere_id,
        ]);
    }
}
