<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Programme;
use App\Models\User;

/**
 * Progression : évaluation consultée par l'administration académique, la scolarité et le coordinateur du programme ;
 * décision confirmée par un détenteur de inscriptions.gerer (administration académique ou scolarité).
 */
class DecisionProgressionPolicy
{
    public function voirProgramme(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::NotesValider, Permission::InscriptionsGerer) || $user->coordonne($programme);
    }

    public function confirmer(User $user): bool
    {
        return $user->aPermission(Permission::InscriptionsGerer);
    }
}
