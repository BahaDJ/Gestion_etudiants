<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

/**
 * Comptes et rôles. Règles anti-escalade :
 * - personne ne modifie ses propres rôles ni son propre statut ;
 * - un rôle système ne s'attribue / ne se retire qu'avec « roles.attribuer_systeme » ;
 * - un compte qui détient un rôle système n'est modifiable que par un détenteur de cette permission.
 */
class UserPolicy
{
    public function viewAny(User $acteur): bool
    {
        return $acteur->aPermission(Permission::UtilisateursVoir);
    }

    public function view(User $acteur, User $cible): bool
    {
        return $acteur->aPermission(Permission::UtilisateursVoir);
    }

    public function create(User $acteur): bool
    {
        return $acteur->aPermission(Permission::UtilisateursGerer);
    }

    public function update(User $acteur, User $cible): bool
    {
        return $acteur->aPermission(Permission::UtilisateursGerer) && $this->peutToucher($acteur, $cible);
    }

    public function changerStatut(User $acteur, User $cible): bool
    {
        return $acteur->id !== $cible->id && $this->update($acteur, $cible);
    }

    public function attribuerRole(User $acteur, User $cible, Role $role): bool
    {
        return $acteur->id !== $cible->id
            && $acteur->aPermission($role->permissionPourAttribuer())
            && $this->peutToucher($acteur, $cible);
    }

    /**
     * Renvoyer ou révoquer l'invitation d'activation d'un autre compte (opération de sécurité : utilisateurs.gerer).
     * Les gestionnaires de fiches renvoient celle du compte lié à LEUR fiche via EtudiantPolicy / EnseignantPolicy.
     */
    public function gererInvitation(User $acteur, User $cible): bool
    {
        return $acteur->id !== $cible->id && $this->update($acteur, $cible);
    }

    /** Périmètre d'un coordinateur (programmes confiés). */
    public function gererCoordination(User $acteur, User $cible): bool
    {
        return $this->attribuerRole($acteur, $cible, Role::Coordinateur);
    }

    private function peutToucher(User $acteur, User $cible): bool
    {
        $cibleSysteme = array_filter($cible->roles(), fn (Role $r): bool => $r->estSysteme()) !== [];

        return ! $cibleSysteme || $acteur->aPermission(Permission::RolesAttribuerSysteme);
    }
}
