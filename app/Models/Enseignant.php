<?php

namespace App\Models;

use Database\Factories\EnseignantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nom
 * @property string $prenom
 * @property string $email
 * @property bool $actif
 * @property int|null $user_id Compte lié (D09) ; jamais affectable en masse.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read int|null $matieres_count
 * @property-read int|null $affectations_count
 * @property-read int|null $affectations_en_cours_count
 */
#[Fillable(['nom', 'prenom', 'email', 'actif'])]
class Enseignant extends Model
{
    /** @use HasFactory<EnseignantFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Matiere, $this>
     */
    public function matieres(): HasMany
    {
        return $this->hasMany(Matiere::class);
    }

    /**
     * @return HasMany<AffectationEnseignant, $this>
     */
    public function affectations(): HasMany
    {
        return $this->hasMany(AffectationEnseignant::class);
    }

    /**
     * @param  Builder<Enseignant>  $query
     * @return Builder<Enseignant>
     */
    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('actif', true);
    }

    /**
     * Compte utilisateur lié (D09).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
