<?php

namespace App\Services;

use App\Models\InvitationCompte;
use App\Models\User;
use App\Notifications\InvitationCompteNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Invitations d'activation des comptes provisionnés (premier accès), distinctes de la réinitialisation du mot de
 * passe (Fortify, comptes déjà activés). Jeton de 256 bits, seule son empreinte SHA-256 est stockée ; usage unique ;
 * expiration propre (scolarite.invitations.expiration_heures) ; une seule invitation en attente par compte (index
 * partiel) : en créer une nouvelle révoque la précédente. Le jeton clair n'existe qu'en mémoire, le temps de l'envoi ;
 * il n'est jamais journalisé. L'envoi a lieu après validation de la transaction.
 */
class InvitationCompteService
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * Crée une invitation (révoque l'éventuelle précédente) et programme son envoi après la transaction en cours.
     *
     * @throws ValidationException
     */
    public function inviter(User $user): InvitationCompte
    {
        [$invitation, $jeton] = DB::transaction(function () use ($user): array {
            $verrouille = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($verrouille->active_le !== null) {
                throw ValidationException::withMessages(['invitation' => ['Ce compte est déjà activé : utilisez la réinitialisation du mot de passe.']]);
            }

            if (! $verrouille->actif) {
                throw ValidationException::withMessages(['invitation' => ['Ce compte est désactivé : réactivez-le avant de l\'inviter.']]);
            }

            $this->revoquerEnAttente($verrouille, 'remplacee');
            $jeton = bin2hex(random_bytes(32));
            $invitation = new InvitationCompte;
            $invitation->forceFill([
                'user_id' => $verrouille->id,
                'jeton_hash' => self::empreinte($jeton),
                'expire_le' => now()->addHours(max(1, (int) config('scolarite.invitations.expiration_heures'))),
                'creee_par' => Auth::id(),
            ])->save();
            $this->journal->enregistrer('compte.invitation_creee', $verrouille, ['invitation_id' => $invitation->id, 'expire_le' => $invitation->expire_le->toIso8601String()]);

            return [$invitation, $jeton];
        });

        DB::afterCommit(fn () => $this->envoyer($invitation, $jeton));

        return $invitation;
    }

    /**
     * Envoi synchrone : le résultat réel du transport est enregistré (envoyee_le ou echec_envoi_le), jamais supposé.
     * Un échec n'annule rien ; l'administrateur renvoie une nouvelle invitation (nouveau jeton).
     */
    public function envoyer(InvitationCompte $invitation, string $jeton): bool
    {
        try {
            $invitation->user->notify(new InvitationCompteNotification($jeton, $invitation->expire_le));
            $invitation->forceFill(['envoyee_le' => now(), 'echec_envoi_le' => null, 'erreur_envoi' => null])->save();

            return true;
        } catch (Throwable $e) {
            report($e);
            $invitation->forceFill(['echec_envoi_le' => now(), 'erreur_envoi' => mb_substr(class_basename($e), 0, 120)])->save();
            $this->journal->enregistrer('compte.invitation_echec', $invitation->user, ['invitation_id' => $invitation->id, 'erreur' => class_basename($e)]);

            return false;
        }
    }

    public function revoquer(User $user, string $motif): int
    {
        return DB::transaction(function () use ($user, $motif): int {
            $nombre = $this->revoquerEnAttente($user, $motif);

            if ($nombre > 0) {
                $this->journal->enregistrer('compte.invitation_revoquee', $user, ['motif' => $motif]);
            }

            return $nombre;
        });
    }

    /**
     * Invitation utilisable pour ce jeton (en attente, non expirée, compte actif), sinon null : un jeton inconnu,
     * expiré, utilisé ou révoqué donne la même réponse (aucune information sur l'existence d'un compte).
     */
    public function valide(string $jeton): ?InvitationCompte
    {
        if (! preg_match('/^[0-9a-f]{64}$/', $jeton)) {
            return null;
        }

        $invitation = InvitationCompte::query()->with('user')->where('jeton_hash', self::empreinte($jeton))->first();

        return $invitation !== null && $invitation->enAttente() && $invitation->user->actif && $invitation->user->active_le === null ? $invitation : null;
    }

    /**
     * Activation : définit le mot de passe du compte auquel le jeton est lié (jamais un autre), consomme l'invitation
     * sous verrou (usage unique, même en cas de requêtes concurrentes) et date l'activation. Ne connecte pas.
     *
     * @throws ValidationException
     */
    public function activer(string $jeton, string $motDePasse): User
    {
        return DB::transaction(function () use ($jeton, $motDePasse): User {
            $invitation = $this->valide($jeton);
            $verrouillee = $invitation ? InvitationCompte::query()->whereKey($invitation->id)->lockForUpdate()->first() : null;

            if ($verrouillee === null || ! $verrouillee->enAttente()) {
                throw ValidationException::withMessages(['jeton' => [self::MESSAGE_INVALIDE]]);
            }

            $user = User::query()->whereKey($verrouillee->user_id)->lockForUpdate()->firstOrFail();

            if (! $user->actif || $user->active_le !== null) {
                throw ValidationException::withMessages(['jeton' => [self::MESSAGE_INVALIDE]]);
            }

            $user->forceFill(['password' => $motDePasse, 'active_le' => now(), 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            $verrouillee->forceFill(['acceptee_le' => now()])->save();
            $this->revoquerEnAttente($user, 'compte_active');
            $this->journal->enregistrer('compte.active', $user, ['invitation_id' => $verrouillee->id]);

            return $user;
        });
    }

    /**
     * Activation par un autre chemin sûr (réinitialisation du mot de passe, première connexion d'un compte antérieur) :
     * date l'activation et révoque les invitations devenues inutiles. Ne change aucun mot de passe.
     */
    public function constaterActivation(User $user, string $origine): void
    {
        DB::transaction(function () use ($user, $origine): void {
            $mis = User::query()->whereKey($user->id)->whereNull('active_le')->update(['active_le' => now()]);

            if ($mis > 0) {
                $this->revoquerEnAttente($user, 'compte_active');
                $this->journal->enregistrer('compte.active', $user, ['origine' => $origine]);
            }
        });
    }

    public const MESSAGE_INVALIDE = 'Ce lien d\'activation est invalide, expiré ou déjà utilisé. Demandez un nouveau lien à l\'administration.';

    public static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    private function revoquerEnAttente(User $user, string $motif): int
    {
        return InvitationCompte::query()->where('user_id', $user->id)->whereNull('acceptee_le')->whereNull('revoquee_le')
            ->update(['revoquee_le' => now(), 'motif_revocation' => $motif, 'updated_at' => now()]);
    }
}
