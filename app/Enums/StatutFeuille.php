<?php

namespace App\Enums;

/**
 * Cycle de vie d'une feuille de notes :
 * brouillon → soumise → en_revue → approuvee → publiee → verrouillee,
 * avec renvoi possible (soumise | en_revue → brouillon, motif obligatoire).
 */
enum StatutFeuille: string
{
    case Brouillon = 'brouillon';
    case Soumise = 'soumise';
    case EnRevue = 'en_revue';
    case Approuvee = 'approuvee';
    case Publiee = 'publiee';
    case Verrouillee = 'verrouillee';

    /**
     * @return list<self>
     */
    public function suivants(): array
    {
        return match ($this) {
            self::Brouillon => [self::Soumise],
            self::Soumise => [self::EnRevue, self::Brouillon],
            self::EnRevue => [self::Approuvee, self::Brouillon],
            // Approuvée → en revue : uniquement par la résolution d'un écart d'effectif (D-GOV-03), qui exige une nouvelle approbation.
            self::Approuvee => [self::Publiee, self::EnRevue],
            self::Publiee => [self::Verrouillee],
            self::Verrouillee => [],
        };
    }

    public function peutAller(self $cible): bool
    {
        return in_array($cible, $this->suivants(), true);
    }

    /** Résultat officiel : visible par l'étudiant, jamais modifié hors correction. */
    public function estPubliee(): bool
    {
        return in_array($this, [self::Publiee, self::Verrouillee], true);
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Soumise => 'Soumise',
            self::EnRevue => 'En revue',
            self::Approuvee => 'Approuvée',
            self::Publiee => 'Publiée',
            self::Verrouillee => 'Verrouillée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Brouillon => 'zinc',
            self::Soumise => 'sky',
            self::EnRevue => 'amber',
            self::Approuvee => 'indigo',
            self::Publiee => 'green',
            self::Verrouillee => 'emerald',
        };
    }
}
