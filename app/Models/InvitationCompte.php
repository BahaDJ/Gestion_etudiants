<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Invitation d'activation d'un compte (jamais une réinitialisation de mot de passe). Seule l'empreinte du jeton
 * est stockée ; écrite uniquement par InvitationCompteService.
 *
 * @property int $id
 * @property int $user_id
 * @property string $jeton_hash
 * @property CarbonImmutable $expire_le
 * @property CarbonImmutable|null $envoyee_le
 * @property CarbonImmutable|null $echec_envoi_le
 * @property string|null $erreur_envoi
 * @property CarbonImmutable|null $acceptee_le
 * @property CarbonImmutable|null $revoquee_le
 * @property string|null $motif_revocation
 * @property int|null $creee_par
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
class InvitationCompte extends Model
{
    public const EN_ATTENTE = 'en_attente';

    public const ECHEC_ENVOI = 'echec_envoi';

    public const EXPIREE = 'expiree';

    public const ACCEPTEE = 'acceptee';

    public const REVOQUEE = 'revoquee';

    protected $table = 'invitations_compte';

    protected $guarded = ['*'];

    protected $hidden = ['jeton_hash'];

    protected function casts(): array
    {
        return [
            'expire_le' => 'immutable_datetime',
            'envoyee_le' => 'immutable_datetime',
            'echec_envoi_le' => 'immutable_datetime',
            'acceptee_le' => 'immutable_datetime',
            'revoquee_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statut(): string
    {
        return match (true) {
            $this->acceptee_le !== null => self::ACCEPTEE,
            $this->revoquee_le !== null => self::REVOQUEE,
            $this->expire_le->isPast() => self::EXPIREE,
            $this->envoyee_le === null && $this->echec_envoi_le !== null => self::ECHEC_ENVOI,
            default => self::EN_ATTENTE,
        };
    }

    public function enAttente(): bool
    {
        return $this->statut() === self::EN_ATTENTE || $this->statut() === self::ECHEC_ENVOI;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function libelle(string $statut): array
    {
        return match ($statut) {
            self::EN_ATTENTE => ['Invitation envoyée', 'sky'],
            self::ECHEC_ENVOI => ['Envoi échoué', 'red'],
            self::EXPIREE => ['Invitation expirée', 'amber'],
            self::ACCEPTEE => ['Invitation acceptée', 'green'],
            default => ['Invitation révoquée', 'zinc'],
        };
    }
}
