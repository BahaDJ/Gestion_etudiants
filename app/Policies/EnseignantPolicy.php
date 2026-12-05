<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Enseignant;
use App\Models\User;

class EnseignantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }

    /** Liaison / déliaison d'un compte (D09). */
    public function gererCompte(User $user, Enseignant $enseignant): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }
}
