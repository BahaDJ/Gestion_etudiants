<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property UserRole $role Colonne historique gelée, plus lue par l'application (voir user_roles).
 * @property bool $actif
 * @property CarbonImmutable|null $active_le Activation (mot de passe défini par son titulaire) ; null : jamais constatée.
 * @property CarbonImmutable|null $derniere_connexion_le
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, RoleUtilisateur> $attributionsRoles
 * @property-read InvitationCompte|null $derniereInvitation
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Valeur par défaut = rôle de moindre privilège. « role » n'est volontairement pas
     * dans #[Fillable] : il ne peut jamais être affecté en masse depuis une requête.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'etudiant',
        'actif' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'actif' => 'boolean',
            'active_le' => 'immutable_datetime',
            'derniere_connexion_le' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<InvitationCompte, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(InvitationCompte::class);
    }

    /**
     * @return HasOne<InvitationCompte, $this>
     */
    public function derniereInvitation(): HasOne
    {
        return $this->hasOne(InvitationCompte::class)->latestOfMany();
    }

    /**
     * État d'accès affiché : desactive | active | invitation (en_attente, echec_envoi, expiree, revoquee) | non_suivi
     * (compte antérieur aux invitations, jamais connecté depuis : activation inconnue).
     */
    public function etatAcces(): string
    {
        return match (true) {
            ! $this->actif => 'desactive',
            $this->active_le !== null => 'active',
            $this->derniereInvitation !== null => $this->derniereInvitation->statut(),
            default => 'non_suivi',
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function libelleEtatAcces(string $etat): array
    {
        return match ($etat) {
            'desactive' => ['Désactivé', 'zinc'],
            'active' => ['Activé', 'green'],
            'non_suivi' => ['Activation non suivie', 'zinc'],
            InvitationCompte::ACCEPTEE => ['Activé', 'green'],
            default => InvitationCompte::libelle($etat),
        };
    }

    /**
     * Rôles attribués (RBAC). « actif » et les rôles ne sont jamais assignables en masse :
     * seuls UtilisateurService et RoleService les écrivent.
     *
     * @return HasMany<RoleUtilisateur, $this>
     */
    public function attributionsRoles(): HasMany
    {
        return $this->hasMany(RoleUtilisateur::class);
    }

    /**
     * Programmes confiés à ce compte en tant que coordinateur (périmètre).
     *
     * @return BelongsToMany<Programme, $this>
     */
    public function programmesCoordonnes(): BelongsToMany
    {
        return $this->belongsToMany(Programme::class, 'programme_coordinateurs');
    }

    /**
     * @return list<Role>
     */
    public function roles(): array
    {
        return array_values(array_map(fn (RoleUtilisateur $attribution): Role => $attribution->role, $this->attributionsRoles->all()));
    }

    public function aRole(Role ...$roles): bool
    {
        return array_intersect(
            array_map(fn (Role $r): string => $r->value, $roles),
            array_map(fn (Role $r): string => $r->value, $this->roles()),
        ) !== [];
    }

    /**
     * Permissions effectives = union des permissions des rôles. Un compte désactivé n'en a aucune.
     */
    public function aPermission(Permission ...$permissions): bool
    {
        if (! $this->actif) {
            return false;
        }

        foreach ($this->roles() as $role) {
            if (array_intersect(
                array_map(fn (Permission $p): string => $p->value, $permissions),
                array_map(fn (Permission $p): string => $p->value, $role->permissions()),
            ) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Le coordinateur n'agit que sur les programmes qui lui sont confiés, et seulement tant qu'il a le rôle.
     */
    public function coordonne(Programme $programme): bool
    {
        return $this->aPermission(Permission::ProgrammesCoordonner)
            && $this->programmesCoordonnes()->whereKey($programme->getKey())->exists();
    }

    /**
     * Périmètre enseignant : fiche liée active ET affectation en cours aujourd'hui sur cette matière de programme
     * (même règle que AffectationEnseignant::etat) ; avec $actuellement = false, toute affectation passée ou
     * présente (consultation de l'historique). Sans permission notes.saisir_siennes, toujours faux.
     */
    public function enseigne(int $programmeMatiereId, bool $actuellement = true): bool
    {
        if (! $this->aPermission(Permission::NotesSaisirSiennes)) {
            return false;
        }

        $enseignant = $this->enseignant;

        if ($enseignant === null || ! $enseignant->actif) {
            return false;
        }

        $aujourdhui = today()->toDateString();

        return AffectationEnseignant::query()
            ->where('enseignant_id', $enseignant->id)
            ->where('programme_matiere_id', $programmeMatiereId)
            ->whereDate('date_debut', '<=', $aujourdhui)
            ->when($actuellement, fn ($q) => $q->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $aujourdhui)))
            ->exists();
    }

    /**
     * Fiche enseignant liée à ce compte (D09).
     *
     * @return HasOne<Enseignant, $this>
     */
    public function enseignant(): HasOne
    {
        return $this->hasOne(Enseignant::class);
    }

    /**
     * Fiche étudiant liée à ce compte (même règle que D09 : liaison explicite, jamais par e-mail).
     *
     * @return HasOne<Etudiant, $this>
     */
    public function etudiant(): HasOne
    {
        return $this->hasOne(Etudiant::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
