<?php

namespace App\Enums;

enum StatutCapitalisation: string
{
    case Proposee = 'proposee';
    case Approuvee = 'approuvee';
    case Rejetee = 'rejetee';
    case Revoquee = 'revoquee';

    public function libelle(): string
    {
        return match ($this) {
            self::Proposee => 'Proposée',
            self::Approuvee => 'Approuvée',
            self::Rejetee => 'Rejetée',
            self::Revoquee => 'Révoquée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Proposee => 'sky',
            self::Approuvee => 'green',
            self::Rejetee, self::Revoquee => 'red',
        };
    }
}
