<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Classe;
use App\Models\User;

/**
 * Classes : lecture avec « structure.voir », écriture avec « structure.gerer ». Une classe n'est jamais
 * supprimée (elle porte l'historique des inscriptions) : elle est archivée (actif = false).
 */
class ClassePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }

    public function view(User $user, Classe $classe): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }

    public function update(User $user, Classe $classe): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }

    public function changerStatut(User $user, Classe $classe): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }
}
