<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Attribution et retrait des rôles, périmètre des coordinateurs. Les règles « qui peut attribuer quoi »
 * sont dans UserPolicy (vérifiée par chaque appelant) ; ce service garantit les invariants qui ne
 * dépendent pas de l'acteur : dernier super-administrateur actif, périmètre réservé aux coordinateurs,
 * journalisation dans la même transaction et fermeture des sessions après un retrait de droits.
 */
class RoleService
{
    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly SessionsUtilisateurService $sessions,
    ) {}

    public function attribuer(User $cible, Role $role): void
    {
        DB::transaction(function () use ($cible, $role): void {
            $ajoute = DB::table('user_roles')->insertOrIgnore([
                'user_id' => $cible->id,
                'role' => $role->value,
                'attribue_par' => Auth::id(),
            ]);

            if ($ajoute > 0) {
                $this->journal->enregistrer('role.attribue', $cible, ['role' => $role->value]);
            }
        });

        $cible->unsetRelation('attributionsRoles');
    }

    /**
     * @throws ValidationException
     */
    public function retirer(User $cible, Role $role): void
    {
        $retire = DB::transaction(function () use ($cible, $role): bool {
            if ($role === Role::SuperAdmin) {
                $this->verifierPasDernierSuperAdmin($cible);
            }

            $retire = DB::table('user_roles')->where('user_id', $cible->id)->where('role', $role->value)->delete() > 0;

            if (! $retire) {
                return false;
            }

            $details = ['role' => $role->value];

            if ($role === Role::Coordinateur) {
                $details['coordinations_retirees'] = DB::table('programme_coordinateurs')->where('user_id', $cible->id)->delete();
            }

            $this->journal->enregistrer('role.retire', $cible, $details);

            return true;
        });

        $cible->unsetRelation('attributionsRoles');

        if ($retire) {
            $this->sessions->revoquer($cible);
        }
    }

    /**
     * @throws ValidationException
     */
    public function coordonner(User $cible, Programme $programme): void
    {
        if (! $cible->aRole(Role::Coordinateur)) {
            throw ValidationException::withMessages(['programme_id' => ['Seul un compte ayant le rôle « Coordinateur de programme » peut se voir confier un programme.']]);
        }

        DB::transaction(function () use ($cible, $programme): void {
            $ajoute = DB::table('programme_coordinateurs')->insertOrIgnore([
                'programme_id' => $programme->id,
                'user_id' => $cible->id,
                'attribue_par' => Auth::id(),
            ]);

            if ($ajoute > 0) {
                $this->journal->enregistrer('coordination.ajoutee', $cible, ['programme_id' => $programme->id]);
            }
        });
    }

    public function retirerCoordination(User $cible, Programme $programme): void
    {
        DB::transaction(function () use ($cible, $programme): void {
            if (DB::table('programme_coordinateurs')->where('user_id', $cible->id)->where('programme_id', $programme->id)->delete() > 0) {
                $this->journal->enregistrer('coordination.retiree', $cible, ['programme_id' => $programme->id]);
            }
        });
    }

    /**
     * À appeler dans une transaction : verrouille les super-administrateurs actifs pour que deux retraits
     * concurrents ne puissent pas laisser l'application sans aucun super-administrateur.
     *
     * @throws ValidationException
     */
    public function verifierPasDernierSuperAdmin(User $cible): void
    {
        $actifs = User::query()
            ->where('actif', true)
            ->whereIn('id', DB::table('user_roles')->select('user_id')->where('role', Role::SuperAdmin->value))
            ->lockForUpdate()
            ->pluck('id');

        if ($actifs->contains($cible->id) && $actifs->count() === 1) {
            throw ValidationException::withMessages(['role' => ['Ce compte est le dernier super-administrateur actif : désignez-en un autre d\'abord.']]);
        }
    }
}
