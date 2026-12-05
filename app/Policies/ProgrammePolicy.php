<?php

namespace App\Policies;

use App\Models\Programme;
use App\Models\User;

/**
 * Programmes : lecture et cycle de vie réservés aux administrateurs (D17, approbateur unique provisoire).
 */
class ProgrammePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Programme $programme): bool
    {
        return $user->isAdmin();
    }

    public function changerStatut(User $user, Programme $programme): bool
    {
        return $user->isAdmin();
    }

    public function dupliquer(User $user, Programme $programme): bool
    {
        return $user->isAdmin();
    }
}
