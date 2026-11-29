<?php

namespace App\Policies;

use App\Models\Programme;
use App\Models\User;

/**
 * Le catalogue des programmes (y compris les brouillons issus de l'import) est réservé aux administrateurs.
 * Aucun droit de lecture n'est accordé aux enseignants tant que la décision D09 (compte enseignant lié à
 * un enseignant) n'est pas prise.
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
}
