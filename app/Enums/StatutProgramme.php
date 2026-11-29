<?php

namespace App\Enums;

/**
 * Cycle de vie d'un programme. Un programme « brouillon » (par exemple issu de l'import des fiches
 * matières) n'est jamais un programme officiel : il ne peut ni recevoir de classe ni de note.
 */
enum StatutProgramme: string
{
    case Brouillon = 'brouillon';
    case Valide = 'valide';
    case Archive = 'archive';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $statut): string => $statut->value, self::cases());
    }
}
