<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\User;

/**
 * Inscriptions (D08) : lecture avec le dossier étudiant, écriture avec « inscriptions.gerer » (scolarité, administration).
 */
class InscriptionPolicy
{
    public function viewAny(User $user, Etudiant $etudiant): bool
    {
        return $user->aPermission(Permission::EtudiantsVoir);
    }

    public function create(User $user, Etudiant $etudiant): bool
    {
        return $user->aPermission(Permission::InscriptionsGerer);
    }

    public function cloturer(User $user, Inscription $inscription): bool
    {
        return $user->aPermission(Permission::InscriptionsGerer);
    }
}
