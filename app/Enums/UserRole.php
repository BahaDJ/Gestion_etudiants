<?php

namespace App\Enums;

/**
 * Rôles applicatifs (users.role). Les valeurs sont figées dans la migration
 * et dans la contrainte CHECK de la base : toute nouvelle valeur exige une migration.
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Enseignant = 'enseignant';
    case Etudiant = 'etudiant';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
