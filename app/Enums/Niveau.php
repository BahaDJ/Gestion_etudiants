<?php

namespace App\Enums;

/**
 * Niveau d'un programme (licence). Les valeurs correspondent à la contrainte CHECK de
 * programmes.niveau. La plage de semestres de chaque niveau (L1 = S1-S2, L2 = S3-S4, L3 = S5-S6)
 * est une convention de la structure LMD, déduite des fiches : aucune fiche ne l'énonce.
 */
enum Niveau: string
{
    case L1 = 'L1';
    case L2 = 'L2';
    case L3 = 'L3';

    /**
     * @return list<int>
     */
    public function semestres(): array
    {
        return match ($this) {
            self::L1 => [1, 2],
            self::L2 => [3, 4],
            self::L3 => [5, 6],
        };
    }

    public function accepteSemestre(int $semestre): bool
    {
        return in_array($semestre, $this->semestres(), true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $niveau): string => $niveau->value, self::cases());
    }
}
