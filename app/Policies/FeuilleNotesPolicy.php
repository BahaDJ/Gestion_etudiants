<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutFeuille;
use App\Models\FeuilleNotes;
use App\Models\ProgrammeMatiere;
use App\Models\User;

/**
 * Droits sur les feuilles de notes. Enseignant : uniquement ses matières en cours (saisie, soumission).
 * Coordinateur : revue (prise en revue, renvoi) dans ses programmes, sans approbation. Administrateur académique
 * (notes.valider) : revue, approbation, publication, verrouillage. Personne ne revoit ni n'approuve sa propre
 * soumission. Scolarité (notes.voir) : consultation seule. L'état de départ est vérifié par FeuilleNotesService.
 */
class FeuilleNotesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::NotesVoir, Permission::NotesSaisirSiennes, Permission::ProgrammesCoordonner);
    }

    /**
     * D-GOV-02 (moindre privilège) : le circuit interne (brouillon, soumise, en revue, approuvée) n'est visible que par
     * notes.valider, le coordinateur du programme et l'enseignant de la matière ; notes.voir seul (scolarité) ne voit
     * que les feuilles officielles (publiées ou verrouillées).
     */
    public function view(User $user, FeuilleNotes $feuille): bool
    {
        return $user->aPermission(Permission::NotesValider)
            || ($user->aPermission(Permission::NotesVoir) && $feuille->statut->estPubliee())
            || $this->coordonne($user, $feuille)
            || $user->enseigne($feuille->programme_matiere_id, actuellement: false);
    }

    /**
     * Circuit interne d'une feuille (journal, motifs de renvoi) : tout lecteur sauf l'accès « officiel » de notes.voir.
     */
    public function voirCircuit(User $user, FeuilleNotes $feuille): bool
    {
        return $user->aPermission(Permission::NotesValider)
            || $this->coordonne($user, $feuille)
            || $user->enseigne($feuille->programme_matiere_id, actuellement: false);
    }

    /**
     * Demandes de correction (motifs internes) : administration académique et enseignant de la matière seulement.
     */
    public function voirCorrections(User $user, FeuilleNotes $feuille): bool
    {
        return $user->aPermission(Permission::NotesValider) || $user->enseigne($feuille->programme_matiere_id, actuellement: false);
    }

    public function create(User $user, ProgrammeMatiere $programmeMatiere): bool
    {
        return $user->enseigne($programmeMatiere->id);
    }

    public function saisir(User $user, FeuilleNotes $feuille): bool
    {
        return $feuille->statut === StatutFeuille::Brouillon && $user->enseigne($feuille->programme_matiere_id);
    }

    public function reviser(User $user, FeuilleNotes $feuille): bool
    {
        return in_array($feuille->statut, [StatutFeuille::Soumise, StatutFeuille::EnRevue], true)
            && ($user->aPermission(Permission::NotesValider) || $this->coordonne($user, $feuille))
            && $feuille->soumise_par !== $user->id;
    }

    public function approuver(User $user, FeuilleNotes $feuille): bool
    {
        return $feuille->statut === StatutFeuille::EnRevue
            && $user->aPermission(Permission::NotesValider)
            && $feuille->soumise_par !== $user->id;
    }

    /**
     * D-GOV-03 : résolution d'un écart d'effectif (retrait ou confirmation), réservée à l'administration académique.
     */
    public function resoudreEcart(User $user, FeuilleNotes $feuille): bool
    {
        return in_array($feuille->statut, [StatutFeuille::Soumise, StatutFeuille::EnRevue, StatutFeuille::Approuvee], true)
            && $user->aPermission(Permission::NotesValider);
    }

    public function publier(User $user, FeuilleNotes $feuille): bool
    {
        return $feuille->statut === StatutFeuille::Approuvee && $user->aPermission(Permission::NotesValider);
    }

    public function verrouiller(User $user, FeuilleNotes $feuille): bool
    {
        return $feuille->statut === StatutFeuille::Publiee && $user->aPermission(Permission::NotesValider);
    }

    /**
     * Enseignant : tant que la feuille est publiée (pas après verrouillage). Administrateur : publiée ou verrouillée.
     */
    public function demanderCorrection(User $user, FeuilleNotes $feuille): bool
    {
        return ($feuille->statut->estPubliee() && $user->aPermission(Permission::NotesValider))
            || ($feuille->statut === StatutFeuille::Publiee && $user->enseigne($feuille->programme_matiere_id, actuellement: false));
    }

    private function coordonne(User $user, FeuilleNotes $feuille): bool
    {
        return $user->aPermission(Permission::ProgrammesCoordonner) && $user->coordonne($feuille->programmeMatiere->unite->programme);
    }
}
