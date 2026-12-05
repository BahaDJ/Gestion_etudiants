<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Matiere;
use App\Models\User;

/**
 * La gestion des matières est une responsabilité exclusive des administrateurs.
 * Un étudiant ou un enseignant authentifié n'obtient aucun droit du seul fait d'être connecté.
 */
class MatierePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }

    public function view(User $user, Matiere $matiere): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }

    public function update(User $user, Matiere $matiere): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }

    public function delete(User $user, Matiere $matiere): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }
}
