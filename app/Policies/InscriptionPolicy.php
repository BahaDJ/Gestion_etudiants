<?php

namespace App\Policies;

use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\User;

/**
 * Inscriptions (D08) : réservées aux administrateurs, comme le dossier étudiant.
 */
class InscriptionPolicy
{
    public function viewAny(User $user, Etudiant $etudiant): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user, Etudiant $etudiant): bool
    {
        return $user->isAdmin();
    }

    public function cloturer(User $user, Inscription $inscription): bool
    {
        return $user->isAdmin();
    }
}
