<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutProgramme;
use App\Models\Programme;
use App\Models\User;

/**
 * Programmes (D17). L'administration académique a tout le cycle de vie ; un coordinateur ne voit que
 * les programmes qui lui sont confiés et ne peut que les soumettre à la revue (il n'approuve jamais).
 */
class ProgrammePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::ProgrammesVoir, Permission::ProgrammesCoordonner);
    }

    public function view(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::ProgrammesVoir) || $user->coordonne($programme);
    }

    /**
     * Sans cible : peut-il demander au moins une transition ? Avec cible : celle-ci précisément.
     */
    public function changerStatut(User $user, Programme $programme, ?StatutProgramme $cible = null): bool
    {
        if ($user->aPermission(Permission::ProgrammesGerer)) {
            return true;
        }

        return $user->coordonne($programme)
            && ($cible === null ? in_array(StatutProgramme::EnRevue, $programme->statut->transitionsPossibles(), true) : $cible === StatutProgramme::EnRevue);
    }

    /** Création d'un brouillon : administration académique. */
    public function create(User $user): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer);
    }

    /**
     * Édition d'un brouillon (le statut est vérifié par EditionProgrammeService, sous verrou). Un coordinateur
     * ne modifie pas encore le contenu des programmes qu'il coordonne : décision institutionnelle en attente.
     */
    public function modifier(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer);
    }

    /** Validation directe par un approbateur unique (workflow provisoire) : jamais par un coordinateur. */
    public function valider(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer);
    }

    public function dupliquer(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer);
    }
}
