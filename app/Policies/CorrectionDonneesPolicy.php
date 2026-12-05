<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CorrectionDonnees;
use App\Models\Programme;
use App\Models\User;

/**
 * Corrections de données sources (D12). Autorité provisoire (à confirmer, D12) : l'administration académique
 * (« programmes.gerer ») revoit, décide et applique ; un coordinateur peut proposer et soumettre des corrections
 * sur les programmes qui lui sont confiés, sans jamais décider. Le périmètre est toujours celui du programme de
 * la correction ; le statut est revérifié par CorrectionDonneesService sous verrou. Aucune nouvelle permission :
 * un super-administrateur sans rôle académique n'a aucun droit ici.
 */
class CorrectionDonneesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::ProgrammesVoir, Permission::ProgrammesCoordonner);
    }

    public function view(User $user, CorrectionDonnees $correction): bool
    {
        return $user->aPermission(Permission::ProgrammesVoir) || $user->coordonne($correction->programme);
    }

    /** Proposer une correction sur un élément de ce programme. */
    public function create(User $user, Programme $programme): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer) || $user->coordonne($programme);
    }

    /** Soumettre à la revue : l'administration, ou le coordinateur auteur de la proposition. */
    public function soumettre(User $user, CorrectionDonnees $correction): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer)
            || ($correction->estAutoProposee($user) && $user->coordonne($correction->programme));
    }

    /** Annuler avant application : l'administration, ou l'auteur s'il garde le programme dans son périmètre. */
    public function annuler(User $user, CorrectionDonnees $correction): bool
    {
        return $this->soumettre($user, $correction);
    }

    /** Approuver ou rejeter : l'administration ; jamais sa propre proposition si la double validation est exigée. */
    public function decider(User $user, CorrectionDonnees $correction): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer)
            && ! (config('scolarite.corrections.double_validation') && $correction->estAutoProposee($user));
    }

    public function appliquer(User $user, CorrectionDonnees $correction): bool
    {
        return $user->aPermission(Permission::ProgrammesGerer);
    }
}
