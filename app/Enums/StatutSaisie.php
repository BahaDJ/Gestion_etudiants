<?php

namespace App\Enums;

/**
 * Nature d'une saisie de note. « Absent » et « Dispensé » ne portent pas de valeur : ce ne sont pas des zéros.
 * Une absence de saisie signifie « non saisie ». Aucune règle de calcul n'est appliquée à « absent » ou
 * « dispensé » : ils ne produisent aucune note officielle (règle institutionnelle non définie).
 */
enum StatutSaisie: string
{
    case Note = 'note';
    case Absent = 'absent';
    case Dispense = 'dispense';

    public function libelle(): string
    {
        return match ($this) {
            self::Note => 'Note',
            self::Absent => 'Absent',
            self::Dispense => 'Dispensé',
        };
    }
}
