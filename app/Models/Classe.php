<?php

namespace App\Models;

use Database\Factories\ClasseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $nom
 * @property bool $actif
 * @property int|null $programme_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Programme|null $programme
 * @property-read int|null $etudiants_count
 * @property-read int|null $inscriptions_actives_count
 */
#[Fillable(['code', 'nom', 'actif', 'programme_id'])]
class Classe extends Model
{
    /** @use HasFactory<ClasseFactory> */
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
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return HasMany<Etudiant, $this>
     */
    public function etudiants(): HasMany
    {
        return $this->hasMany(Etudiant::class);
    }

    /**
     * Historique des inscriptions (D08) ouvertes dans cette classe.
     *
     * @return HasMany<Inscription, $this>
     */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    /**
     * @param  Builder<Classe>  $query
     * @return Builder<Classe>
     */
    public function scopeActives(Builder $query): Builder
    {
        return $query->where('actif', true);
    }
}
