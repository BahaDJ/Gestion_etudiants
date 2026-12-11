<?php

namespace App\Enums;

/**
 * État d'une affectation à une date donnée (AffectationEnseignant::etat), seule règle utilisée par l'API et les pages.
 * Bornes incluses : en cours du jour de début au jour de fin compris.
 */
enum EtatAffectation: string
{
    case AVenir = 'a_venir';
    case EnCours = 'en_cours';
    case Terminee = 'terminee';

    public function libelle(): string
    {
        return match ($this) {
            self::AVenir => 'À venir',
            self::EnCours => 'En cours',
            self::Terminee => 'Terminée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::AVenir => 'sky',
            self::EnCours => 'green',
            self::Terminee => 'zinc',
        };
    }
}
