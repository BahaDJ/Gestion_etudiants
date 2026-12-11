<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutSessionControle;
use App\Models\InscriptionControle;
use App\Models\Programme;
use App\Models\SessionControle;
use App\Models\User;

/**
 * Sessions de contrôle : configuration et cycle par l'administration académique (notes.valider) ; inscriptions
 * administratives par la scolarité ou l'administration (inscriptions.gerer) ; consultation par le coordinateur du
 * programme ; l'étudiant s'inscrit lui-même (dossier.voir_sien, sa fiche seulement, éligibilité vérifiée en service).
 */
class SessionControlePolicy
{
    public function voirProgramme(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::NotesValider, Permission::InscriptionsGerer) || $user->coordonne($programme);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::NotesValider);
    }

    public function update(User $user, SessionControle $session): bool
    {
        return $session->statut !== StatutSessionControle::Cloturee && $user->aPermission(Permission::NotesValider);
    }

    public function inscrireAdministrativement(User $user, SessionControle $session): bool
    {
        return in_array($session->statut, [StatutSessionControle::Inscriptions, StatutSessionControle::Examens], true)
            && $user->aPermission(Permission::InscriptionsGerer);
    }

    public function sInscrire(User $user, SessionControle $session): bool
    {
        return $user->aPermission(Permission::DossierVoirSien) && $user->etudiant !== null
            && $user->etudiant->classe->programme_id === $session->programme_id && $session->periodeInscriptionOuverte();
    }

    public function annulerSienne(User $user, InscriptionControle $inscription): bool
    {
        return $user->aPermission(Permission::DossierVoirSien) && $user->etudiant?->id === $inscription->etudiant_id
            && $inscription->statut === InscriptionControle::INSCRITE;
    }
}
