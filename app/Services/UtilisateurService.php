<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Comptes utilisateurs : création (sans mot de passe connu de l'administrateur : une invitation d'activation est
 * envoyée), modification, activation / désactivation. Les autorisations sont dans UserPolicy. Les comptes des
 * étudiants et enseignants sont provisionnés depuis leur fiche (ProvisionnementCompteService).
 */
class UtilisateurService
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly SessionsUtilisateurService $sessions,
        private readonly JournalAuditService $journal,
        private readonly InvitationCompteService $invitations,
    ) {}

    /**
     * @param  array{search?: ?string, role?: ?string, statut?: ?string, acces?: ?string, per_page?: int}  $filtres
     * @return LengthAwarePaginator<int, User>
     */
    public function paginer(array $filtres): LengthAwarePaginator
    {
        $terme = trim((string) ($filtres['search'] ?? ''));

        return User::query()
            ->with(['attributionsRoles', 'derniereInvitation', 'etudiant:id,user_id,nom,prenom', 'enseignant:id,user_id,nom,prenom'])
            ->when($terme !== '', function (Builder $q) use ($terme): void {
                $motif = '%'.addcslashes($terme, '\\%_').'%';
                $q->where(fn (Builder $g) => $g->where('name', 'ilike', $motif)->orWhere('email', 'ilike', $motif));
            })
            ->when(Role::tryFrom((string) ($filtres['role'] ?? '')), fn (Builder $q, Role $role) => $q->whereHas('attributionsRoles', fn (Builder $r) => $r->where('role', $role->value)))
            ->when(($filtres['statut'] ?? '') === 'actif', fn (Builder $q) => $q->where('actif', true))
            ->when(($filtres['statut'] ?? '') === 'inactif', fn (Builder $q) => $q->where('actif', false))
            ->when(($filtres['acces'] ?? '') === 'active', fn (Builder $q) => $q->whereNotNull('active_le'))
            ->when(($filtres['acces'] ?? '') === 'non_active', fn (Builder $q) => $q->whereNull('active_le'))
            ->when(($filtres['acces'] ?? '') === 'invitation_en_attente', fn (Builder $q) => $q->whereNull('active_le')
                ->whereHas('invitations', fn (Builder $i) => $i->whereNull('acceptee_le')->whereNull('revoquee_le')->where('expire_le', '>', now())))
            ->when(($filtres['acces'] ?? '') === 'invitation_expiree', fn (Builder $q) => $q->whereNull('active_le')
                ->whereHas('invitations', fn (Builder $i) => $i->whereNull('acceptee_le')->whereNull('revoquee_le')->where('expire_le', '<=', now())))
            ->when(($filtres['acces'] ?? '') === 'echec_envoi', fn (Builder $q) => $q->whereNull('active_le')
                ->whereHas('invitations', fn (Builder $i) => $i->whereNull('acceptee_le')->whereNull('revoquee_le')->whereNull('envoyee_le')->whereNotNull('echec_envoi_le')))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate((int) ($filtres['per_page'] ?? 15));
    }

    /**
     * @param  array{name: string, email: string}  $donnees  Données validées (StoreUtilisateurRequest).
     * @param  list<Role>  $roles  Rôles déjà autorisés par l'appelant (UserPolicy::attribuerRole).
     */
    public function creer(array $donnees, array $roles): User
    {
        $user = DB::transaction(function () use ($donnees, $roles): User {
            $user = new User(Arr::only($donnees, ['name', 'email']));
            $user->email = mb_strtolower(trim($user->email));
            // Mot de passe aléatoire jamais communiqué : le titulaire définit le sien via le lien envoyé.
            $user->password = Str::password(40);
            $user->save();

            $this->journal->enregistrer('utilisateur.cree', $user, ['email' => $user->email]);

            foreach ($roles as $role) {
                $this->roles->attribuer($user, $role);
            }

            // Premier accès = invitation d'activation (jamais un lien de réinitialisation), envoyée après validation.
            $this->invitations->inviter($user);

            return $user;
        });

        return $user;
    }

    /**
     * @param  array{name: string, email: string}  $donnees  Données validées (UpdateUtilisateurRequest).
     */
    public function modifier(User $user, array $donnees): User
    {
        $user->fill(Arr::only($donnees, ['name', 'email']));
        $user->email = mb_strtolower(trim($user->email));

        if (! $user->isDirty()) {
            return $user;
        }

        $emailChange = $user->isDirty('email');

        DB::transaction(function () use ($user, $emailChange): void {
            if ($emailChange) {
                $user->email_verified_at = null;
            }

            $this->journal->enregistrer('utilisateur.modifie', $user, ['champs' => array_keys(Arr::except($user->getDirty(), ['email_verified_at']))]);
            $user->save();
        });

        if ($emailChange) {
            $this->sessions->revoquer($user);
            // L'invitation partie vers l'ancienne adresse ne doit plus servir : l'administrateur en renvoie une.
            $this->invitations->revoquer($user, 'email_modifie');
        }

        return $user;
    }

    /**
     * @throws ValidationException
     */
    public function changerStatut(User $user, bool $actif): User
    {
        if ($user->actif === $actif) {
            return $user;
        }

        DB::transaction(function () use ($user, $actif): void {
            if (! $actif && $user->aRole(Role::SuperAdmin)) {
                $this->roles->verifierPasDernierSuperAdmin($user);
            }

            $user->actif = $actif;
            $user->save();
            $this->journal->enregistrer($actif ? 'utilisateur.active' : 'utilisateur.desactive', $user);
        });

        if (! $actif) {
            $this->sessions->revoquer($user);
            $this->invitations->revoquer($user, 'compte_desactive');
        }

        return $user;
    }

    /**
     * Envoie un lien de (ré)initialisation du mot de passe. Aucun mot de passe ne transite par l'administrateur.
     */
    public function envoyerLienReinitialisation(User $user): bool
    {
        $envoye = Password::broker()->sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT;

        if ($envoye) {
            $this->journal->enregistrer('utilisateur.lien_reinitialisation', $user);
        }

        return $envoye;
    }

    public function revoquerSessions(User $user): int
    {
        $nombre = $this->sessions->revoquer($user);
        $this->journal->enregistrer('utilisateur.sessions_revoquees', $user, ['sessions' => $nombre]);

        return $nombre;
    }
}
