<?php

namespace App\Enums;

/**
 * Cycle de vie d'un programme (D17). « valide » est l'état actif : seul un programme valide reçoit
 * des classes et des notes. Les transitions autorisées sont définies ici, une seule fois.
 */
enum StatutProgramme: string
{
    case Brouillon = 'brouillon';
    case EnRevue = 'en_revue';
    case ACorriger = 'a_corriger';
    case Approuve = 'approuve';
    case Valide = 'valide';
    case Archive = 'archive';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $statut): string => $statut->value, self::cases());
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::EnRevue => 'En revue',
            self::ACorriger => 'À corriger',
            self::Approuve => 'Approuvé',
            self::Valide => 'Validé',
            self::Archive => 'Archivé',
        };
    }

    /**
     * @return list<self>
     */
    public function transitionsPossibles(): array
    {
        return match ($this) {
            self::Brouillon => [self::EnRevue],
            self::EnRevue => [self::ACorriger, self::Approuve],
            self::ACorriger => [self::EnRevue],
            self::Approuve => [self::Valide, self::ACorriger],
            self::Valide => [self::Archive],
            self::Archive => [],
        };
    }

    public function peutPasserA(self $cible): bool
    {
        return in_array($cible, $this->transitionsPossibles(), true);
    }

    /**
     * Structure (UE, ECUE, règles) figée pendant la revue, après approbation et après archivage. Un programme
     * actif reste modifiable comme avant D17, sous le verrou existant : coefficients, crédits et pondérations
     * d'une configuration notée ne changent plus.
     */
    public function structureModifiable(): bool
    {
        return ! in_array($this, [self::EnRevue, self::Approuve, self::Archive], true);
    }

    /**
     * L'éditeur de brouillon (EditionProgrammeService) ne modifie qu'un brouillon ou un programme renvoyé en
     * correction. Un programme actif n'y est pas modifiable, même si structureModifiable() le permet encore.
     */
    public function editableEnBrouillon(): bool
    {
        return in_array($this, [self::Brouillon, self::ACorriger], true);
    }
}
