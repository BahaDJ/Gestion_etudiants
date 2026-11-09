<?php

namespace App\Enums;

/**
 * Type d'évaluation d'une note. Les valeurs correspondent à la contrainte CHECK
 * de notes.type (« DS », « EXAMEN », « TP »).
 */
enum TypeNote: string
{
    case DS = 'DS';
    case EXAMEN = 'EXAMEN';
    case TP = 'TP';

    /**
     * Normalise une saisie utilisateur (« ds », « Examen », « tp ») ; null si le type est inconnu.
     */
    public static function fromInput(mixed $valeur): ?self
    {
        if ($valeur instanceof self) {
            return $valeur;
        }

        if (! is_string($valeur)) {
            return null;
        }

        return self::tryFrom(mb_strtoupper(trim($valeur)));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
