<?php

namespace Database\Factories;

use App\Models\Specialite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Données de TEST uniquement : jamais utilisée pour produire des données académiques officielles.
 *
 * @extends Factory<Specialite>
 */
class SpecialiteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'SP'.$this->faker->unique()->numerify('####');

        return [
            'code' => $code,
            'intitule' => 'Spécialité de test '.$code,
            'actif' => true,
        ];
    }
}
