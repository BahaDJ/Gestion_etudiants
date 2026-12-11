<?php

namespace App\Enums;

/**
 * Colonne HISTORIQUE users.role, gelée depuis la migration 2026_12_05_100000 et JAMAIS lue par l'application :
 * modifier cette valeur ne change aucun droit. Les droits viennent uniquement de user_roles (App\Enums\Role),
 * à modifier depuis la page Utilisateurs (RoleService, journalisé). Conservée en attendant l'autorisation
 * explicite de supprimer la colonne (opération destructive) ; valeurs figées par la contrainte CHECK users_role_valide.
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
