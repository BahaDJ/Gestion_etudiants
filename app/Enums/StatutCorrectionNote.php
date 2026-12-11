<?php

namespace App\Enums;

enum StatutCorrectionNote: string
{
    case EnAttente = 'en_attente';
    case Approuvee = 'approuvee';
    case Rejetee = 'rejetee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Approuvee => 'Approuvée',
            self::Rejetee => 'Rejetée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::EnAttente => 'amber',
            self::Approuvee => 'green',
            self::Rejetee => 'zinc',
        };
    }
}
