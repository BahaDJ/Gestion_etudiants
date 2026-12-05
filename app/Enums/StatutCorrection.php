<?php

namespace App\Enums;

/**
 * Cycle de vie d'une correction de donnée source (D12) :
 * proposee → en_revue → approuvee → appliquee, ou rejetee ; annulee avant application ;
 * conflit si la valeur visée a changé (ou si l'élément a été supprimé) depuis la proposition : la correction
 * n'est jamais appliquée sur une valeur périmée ni « rebasée » sans nouvelle revue. Les transitions sont
 * définies ici, une seule fois, et vérifiées par CorrectionDonneesService sous verrou.
 */
enum StatutCorrection: string
{
    case Proposee = 'proposee';
    case EnRevue = 'en_revue';
    case Approuvee = 'approuvee';
    case Rejetee = 'rejetee';
    case Appliquee = 'appliquee';
    case Annulee = 'annulee';
    case Conflit = 'conflit';

    /** Statuts « ouverts » : une seule correction ouverte par champ d'un enregistrement (index partiel). */
    public const OUVERTS = ['proposee', 'en_revue', 'approuvee'];

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $statut): string => $statut->value, self::cases());
    }

    /**
     * Rejetée, appliquée, annulée et conflit sont terminaux : une nouvelle proposition est alors nécessaire.
     *
     * @return list<self>
     */
    public function transitionsPossibles(): array
    {
        return match ($this) {
            self::Proposee => [self::EnRevue, self::Annulee, self::Conflit],
            self::EnRevue => [self::Approuvee, self::Rejetee, self::Annulee, self::Conflit],
            self::Approuvee => [self::Appliquee, self::Annulee, self::Conflit],
            self::Rejetee, self::Appliquee, self::Annulee, self::Conflit => [],
        };
    }

    public function peutPasserA(self $cible): bool
    {
        return in_array($cible, $this->transitionsPossibles(), true);
    }

    public function estOuverte(): bool
    {
        return in_array($this->value, self::OUVERTS, true);
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Proposee => 'Proposée',
            self::EnRevue => 'En revue',
            self::Approuvee => 'Approuvée',
            self::Rejetee => 'Rejetée',
            self::Appliquee => 'Appliquée',
            self::Annulee => 'Annulée',
            self::Conflit => 'Conflit',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Proposee => 'amber',
            self::EnRevue => 'blue',
            self::Approuvee => 'teal',
            self::Rejetee => 'red',
            self::Appliquee => 'green',
            self::Annulee => 'zinc',
            self::Conflit => 'orange',
        };
    }
}
