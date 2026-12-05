<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AffectationEnseignant;
use App\Models\User;

/**
 * Gestion des affectations réservée aux administrateurs. « Un enseignant voit les siennes » est impossible
 * à implémenter sans lien Enseignant ↔ User (décision D09) : par défaut, administrateurs uniquement.
 */
class AffectationEnseignantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }

    public function replace(User $user, AffectationEnseignant $affectation): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }
}
