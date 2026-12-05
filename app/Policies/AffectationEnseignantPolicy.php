<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AffectationEnseignant;
use App\Models\User;

/**
 * Gestion des affectations : lecture avec « structure.voir », écriture avec « structure.gerer ». Un enseignant
 * ne lit que les siennes, par /api/mes-affectations (compte lié, D09), jamais par cette Policy.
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
