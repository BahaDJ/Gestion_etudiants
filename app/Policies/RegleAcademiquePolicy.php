<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutRegleAcademique;
use App\Models\RegleAcademique;
use App\Models\User;

/**
 * Versions de règles académiques : gouvernance de l'administration académique. Deux personnes : l'auteur et le
 * soumettant n'approuvent jamais. Le super-administrateur n'a aucun droit (aucune permission académique).
 */
class RegleAcademiquePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::ReglesAcademiquesGerer, Permission::NotesValider);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::ReglesAcademiquesGerer);
    }

    public function update(User $user, RegleAcademique $version): bool
    {
        return $version->statut === StatutRegleAcademique::Brouillon && $user->aPermission(Permission::ReglesAcademiquesGerer);
    }

    public function soumettre(User $user, RegleAcademique $version): bool
    {
        return $this->update($user, $version);
    }

    public function renvoyer(User $user, RegleAcademique $version): bool
    {
        return $version->statut === StatutRegleAcademique::Soumise && $user->aPermission(Permission::ReglesAcademiquesGerer);
    }

    public function approuver(User $user, RegleAcademique $version): bool
    {
        return $version->statut === StatutRegleAcademique::Soumise
            && $user->aPermission(Permission::ReglesAcademiquesGerer)
            && ! in_array($user->id, [$version->creee_par, $version->soumise_par], true);
    }
}
