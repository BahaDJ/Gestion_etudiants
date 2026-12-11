<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutChoixOption;
use App\Models\ChoixOption;
use App\Models\GroupeOption;
use App\Models\Programme;
use App\Models\User;

/**
 * Options : configuration des groupes par l'administration académique (programmes.gerer) ; validation, rejet et
 * annulation des choix par la scolarité ou l'administration (inscriptions.gerer) ; choix et retrait par l'étudiant
 * pour sa propre fiche (contrôles de période, de programme et de nombre en service).
 */
class ChoixOptionPolicy
{
    public function voirProgramme(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer, Permission::InscriptionsGerer, Permission::NotesValider) || $user->coordonne($programme);
    }

    public function configurer(User $user): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer);
    }

    public function decider(User $user, ChoixOption $choix): bool
    {
        return $user->aPermission(Permission::InscriptionsGerer) && in_array($choix->statut, [StatutChoixOption::Soumis, StatutChoixOption::Valide], true);
    }

    public function choisir(User $user, GroupeOption $groupe): bool
    {
        return $user->aPermission(Permission::DossierVoirSien) && $user->etudiant?->classe->programme_id === $groupe->programme_id;
    }

    public function retirer(User $user, ChoixOption $choix): bool
    {
        return $user->aPermission(Permission::DossierVoirSien) && $user->etudiant?->id === $choix->etudiant_id && $choix->statut === StatutChoixOption::Soumis;
    }
}
