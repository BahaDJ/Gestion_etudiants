<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutCapitalisation;
use App\Models\UeCapitalisee;
use App\Models\User;

/**
 * Capitalisations : proposition par la scolarité ou l'administration académique ; décision et révocation par
 * l'administration académique (notes.valider), jamais par l'auteur de la proposition. Un enseignant ou un étudiant
 * n'a aucun droit d'écriture ; l'étudiant voit ses seules capitalisations approuvées (/mon-parcours).
 */
class UeCapitaliseePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::NotesValider, Permission::InscriptionsGerer);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::NotesValider, Permission::InscriptionsGerer);
    }

    public function decider(User $user, UeCapitalisee $capitalisation): bool
    {
        return $capitalisation->statut === StatutCapitalisation::Proposee && $user->aPermission(Permission::NotesValider)
            && $capitalisation->proposee_par !== $user->id;
    }

    public function revoquer(User $user, UeCapitalisee $capitalisation): bool
    {
        return $capitalisation->statut === StatutCapitalisation::Approuvee && $user->aPermission(Permission::NotesValider);
    }
}
