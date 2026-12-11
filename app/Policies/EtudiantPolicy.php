<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Etudiant;
use App\Models\User;

/**
 * La gestion des dossiers étudiants est une responsabilité exclusive des administrateurs.
 * Un étudiant ou un enseignant authentifié n'obtient aucun droit du seul fait d'être connecté.
 */
class EtudiantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::EtudiantsVoir);
    }

    public function view(User $user, Etudiant $etudiant): bool
    {
        return $user->aPermission(Permission::EtudiantsVoir);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::EtudiantsGerer);
    }

    public function update(User $user, Etudiant $etudiant): bool
    {
        return $user->aPermission(Permission::EtudiantsGerer);
    }

    public function delete(User $user, Etudiant $etudiant): bool
    {
        return $user->aPermission(Permission::EtudiantsGerer);
    }

    /**
     * Lier ou délier le compte de connexion de la fiche (choisir un compte exige aussi utilisateurs.voir).
     */
    public function gererCompte(User $user, Etudiant $etudiant): bool
    {
        return $user->aPermission(Permission::EtudiantsGerer);
    }
}
