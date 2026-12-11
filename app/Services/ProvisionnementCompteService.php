<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UserRole;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Provisionnement automatique du compte de connexion d'une fiche étudiant ou enseignant : création d'un compte
 * NEUF (mot de passe aléatoire inconnu de tous, jamais envoyé), rôle de la fiche uniquement (etudiant ou enseignant,
 * via RoleService / user_roles), liaison par CompteEtudiantService / CompteEnseignantService, invitation d'activation
 * envoyée après validation de la transaction.
 *
 * Jamais de rapprochement par e-mail (D09) : si un compte existe déjà avec l'adresse de la fiche, rien n'est lié ni
 * fusionné ; le conflit est journalisé et laissé à une décision humaine (liaison explicite ou correction d'adresse).
 * Appelé dans la transaction de création de la fiche (tout ou rien) ou seul (régularisation d'une fiche existante).
 */
class ProvisionnementCompteService
{
    public const PROVISIONNE = 'provisionne';

    public const DEJA_LIE = 'deja_lie';

    public const CONFLIT_EMAIL = 'conflit_email';

    public function __construct(
        private readonly RoleService $roles,
        private readonly InvitationCompteService $invitations,
        private readonly CompteEtudiantService $comptesEtudiants,
        private readonly CompteEnseignantService $comptesEnseignants,
        private readonly JournalAuditService $journal,
    ) {}

    public function etudiant(Etudiant $etudiant): string
    {
        return $this->provisionner(
            fn () => Etudiant::query()->whereKey($etudiant->id)->lockForUpdate()->firstOrFail(),
            Role::Etudiant,
            UserRole::Etudiant,
            fn (Etudiant $fiche, User $user) => $this->comptesEtudiants->lier($fiche, $user),
        );
    }

    public function enseignant(Enseignant $enseignant): string
    {
        return $this->provisionner(
            fn () => Enseignant::query()->whereKey($enseignant->id)->lockForUpdate()->firstOrFail(),
            Role::Enseignant,
            UserRole::Enseignant,
            fn (Enseignant $fiche, User $user) => $this->comptesEnseignants->lier($fiche, $user),
        );
    }

    /**
     * Bilan affiché après la création d'une fiche, lu en base (jamais supposé) : compte créé, état réel de l'envoi
     * de l'invitation, ou conflit d'adresse à résoudre.
     *
     * @return array{variant: string, text: string}
     */
    public function bilanCreation(Etudiant|Enseignant $fiche, string $libelleFiche): array
    {
        $user = $fiche->user()->with('derniereInvitation')->first();

        return match (true) {
            $user === null => ['variant' => 'warning', 'text' => "{$libelleFiche} créée, mais aucun compte : l'adresse appartient déjà à un compte existant. Vérifiez-le et liez-le depuis la fiche."],
            $user->derniereInvitation?->envoyee_le !== null => ['variant' => 'success', 'text' => "{$libelleFiche} créée. Compte de connexion créé et invitation d'activation envoyée à {$user->email}."],
            default => ['variant' => 'danger', 'text' => "{$libelleFiche} et compte créés, mais l'invitation n'a pas pu être envoyée : renvoyez-la depuis la fiche après vérification de la messagerie."],
        };
    }

    /**
     * Compte existant dont l'adresse (casse ignorée) est celle de la fiche, s'il y en a un.
     */
    public function compteHomonyme(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    }

    /**
     * @template T of Etudiant|Enseignant
     *
     * @param  \Closure(): T  $verrouiller
     * @param  \Closure(T, User): mixed  $lier
     */
    private function provisionner(\Closure $verrouiller, Role $role, UserRole $roleHistorique, \Closure $lier): string
    {
        try {
            return DB::transaction(function () use ($verrouiller, $role, $roleHistorique, $lier): string {
                $fiche = $verrouiller();

                if ($fiche->user_id !== null) {
                    return self::DEJA_LIE;
                }

                $email = mb_strtolower(trim($fiche->email));
                $homonyme = $this->compteHomonyme($email);

                if ($homonyme !== null) {
                    $this->journal->enregistrer('compte.conflit_email', $fiche, ['user_id' => $homonyme->id]);

                    return self::CONFLIT_EMAIL;
                }

                $user = new User(['name' => trim($fiche->prenom.' '.$fiche->nom), 'email' => $email]);
                // Mot de passe aléatoire jamais communiqué : le titulaire choisit le sien en activant son compte.
                $user->password = Str::password(40);
                // Colonne historique gelée (non lue) : renseignée par cohérence, comme user:create-admin.
                $user->role = $roleHistorique;
                $user->save();

                $this->journal->enregistrer('utilisateur.cree', $user, ['email' => $user->email, 'origine' => $fiche->getTable(), 'fiche_id' => $fiche->id]);
                $this->roles->attribuer($user, $role);
                $lier($fiche, $user->fresh() ?? $user);
                $this->journal->enregistrer('compte.provisionne', $fiche, ['user_id' => $user->id]);
                $this->invitations->inviter($user);

                return self::PROVISIONNE;
            });
        } catch (QueryException $e) {
            // Création concurrente du même compte : l'index d'unicité tranche, rien n'est lié deux fois.
            if ($e->getCode() === '23505') {
                return self::CONFLIT_EMAIL;
            }

            throw $e;
        }
    }
}
