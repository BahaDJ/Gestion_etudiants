<?php

namespace App\Policies;

use App\Models\Etudiant;
use App\Models\User;

/**
 * La gestion des dossiers étudiants est une responsabilité exclusive des administrateurs.
 * Un étudiant ou un enseignant authentifié n'obtient aucun droit du seul fait d'être connecté.
 */
class EtudiantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Etudiant $etudiant): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Etudiant $etudiant): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Etudiant $etudiant): bool
    {
        return $user->isAdmin();
    }
}
