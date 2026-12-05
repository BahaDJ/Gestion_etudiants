<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Attribution d'un rôle à un compte (table user_roles, clé primaire (user_id, role)).
 * Lecture seule côté modèle : les écritures passent exclusivement par App\Services\RoleService.
 *
 * @property int $user_id
 * @property Role $role
 * @property int|null $attribue_par
 * @property Carbon $created_at
 * @property-read User|null $attributeur
 */
class RoleUtilisateur extends Model
{
    protected $table = 'user_roles';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['role' => Role::class, 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function attributeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attribue_par');
    }
}
