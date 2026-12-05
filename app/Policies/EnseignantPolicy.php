<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Enseignant;
use App\Models\User;

/**
 * Fiches enseignants : lecture avec « structure.voir », écriture avec « structure.gerer ». Une fiche n'est
 * jamais supprimée (elle porte l'historique des affectations) : elle est désactivée.
 */
class EnseignantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }

    public function view(User $user, Enseignant $enseignant): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }

    public function update(User $user, Enseignant $enseignant): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }

    public function changerStatut(User $user, Enseignant $enseignant): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }

    /** Liaison / déliaison d'un compte (D09). */
    public function gererCompte(User $user, Enseignant $enseignant): bool
    {
        return $user->aPermission(Permission::StructureGerer);
    }
}
