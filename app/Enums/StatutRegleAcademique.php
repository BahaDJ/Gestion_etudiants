<?php

namespace App\Enums;

/**
 * Cycle d'une version de règles académiques : brouillon (modifiable) → soumise (complète, en attente d'un second
 * approbateur) → approuvée (immuable, en vigueur pour son année, au plus une) → retirée (archivée à l'approbation
 * suivante). Une version soumise peut être renvoyée en brouillon avec un motif.
 */
enum StatutRegleAcademique: string
{
    case Brouillon = 'brouillon';
    case Soumise = 'soumise';
    case Approuvee = 'approuvee';
    case Retiree = 'retiree';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Soumise => 'Soumise (à approuver)',
            self::Approuvee => 'Approuvée (en vigueur)',
            self::Retiree => 'Archivée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Brouillon => 'zinc',
            self::Soumise => 'sky',
            self::Approuvee => 'green',
            self::Retiree => 'amber',
        };
    }
}
