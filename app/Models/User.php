<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserRole;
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
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserRole $role Colonne historique gelée, plus lue par l'application (voir user_roles).
 * @property bool $actif
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, RoleUtilisateur> $attributionsRoles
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
        ];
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
     * Fiche enseignant liée à ce compte (D09).
     *
     * @return HasOne<Enseignant, $this>
     */
    public function enseignant(): HasOne
    {
        return $this->hasOne(Enseignant::class);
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
