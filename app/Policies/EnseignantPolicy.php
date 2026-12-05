<?php

namespace App\Policies;

use App\Models\Enseignant;
use App\Models\User;

class EnseignantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Liaison / déliaison d'un compte (D09) : administrateurs uniquement. */
    public function gererCompte(User $user, Enseignant $enseignant): bool
    {
        return $user->isAdmin();
    }
}
