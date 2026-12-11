<?php

namespace App\Enums;

/**
 * Session de contrôle (rattrapage) : préparation → inscriptions → examens (feuilles de contrôle) → clôturée.
 */
enum StatutSessionControle: string
{
    case Preparation = 'preparation';
    case Inscriptions = 'inscriptions';
    case Examens = 'examens';
    case Cloturee = 'cloturee';

    public function libelle(): string
    {
        return match ($this) {
            self::Preparation => 'En préparation',
            self::Inscriptions => 'Inscriptions ouvertes',
            self::Examens => 'Examens',
            self::Cloturee => 'Clôturée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Preparation => 'zinc',
            self::Inscriptions => 'sky',
            self::Examens => 'amber',
            self::Cloturee => 'green',
        };
    }

    public function suivant(): ?self
    {
        return match ($this) {
            self::Preparation => self::Inscriptions,
            self::Inscriptions => self::Examens,
            self::Examens => self::Cloturee,
            self::Cloturee => null,
        };
    }
}
