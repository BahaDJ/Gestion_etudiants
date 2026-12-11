<?php

namespace App\Enums;

/**
 * Choix d'une UE optionnelle : soumis par l'étudiant → validé ou rejeté (motif) ; un choix soumis peut être retiré
 * par l'étudiant pendant la période ; un choix validé ne peut être annulé que par l'administration (motif).
 */
enum StatutChoixOption: string
{
    case Soumis = 'soumis';
    case Valide = 'valide';
    case Rejete = 'rejete';
    case Retire = 'retire';
    case Annule = 'annule';

    public function libelle(): string
    {
        return match ($this) {
            self::Soumis => 'En attente de validation',
            self::Valide => 'Validé',
            self::Rejete => 'Rejeté',
            self::Retire => 'Retiré',
            self::Annule => 'Annulé',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Soumis => 'sky',
            self::Valide => 'green',
            self::Rejete, self::Annule => 'red',
            self::Retire => 'zinc',
        };
    }

    /**
     * @return list<string>
     */
    public static function actifs(): array
    {
        return [self::Soumis->value, self::Valide->value];
    }
}
