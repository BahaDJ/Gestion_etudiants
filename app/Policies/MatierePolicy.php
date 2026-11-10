<?php

namespace App\Policies;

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
        return $user->isAdmin();
    }

    public function view(User $user, Matiere $matiere): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Matiere $matiere): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Matiere $matiere): bool
    {
        return $user->isAdmin();
    }
}
