<?php

namespace App\Enums;

enum StatutInscription: string
{
    case Active = 'active';
    case Terminee = 'terminee';
    case Transferee = 'transferee';
    case Annulee = 'annulee';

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
            self::Active => 'Active',
            self::Terminee => 'Terminée',
            self::Transferee => 'Transférée',
            self::Annulee => 'Annulée',
        };
    }
}
