<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Programme;
use App\Models\ResultatAcademique;
use App\Models\User;

/**
 * Résultats académiques d'un programme : consultation par l'administration académique et le coordinateur du
 * programme ; figeage et recalcul par l'administration académique seulement. Les étudiants passent par
 * /mes-notes (leurs seuls résultats figés), jamais par ces droits.
 */
class ResultatAcademiquePolicy
{
    public function voirProgramme(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::NotesValider)
            || ($user->aPermission(Permission::ProgrammesCoordonner) && $user->coordonne($programme));
    }

    public function figer(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::NotesValider);
    }

    public function recalculer(User $user, ResultatAcademique $resultat): bool
    {
        return $resultat->actif && $user->aPermission(Permission::NotesValider);
    }
}
