<?php

namespace App\Models;

use App\Enums\StatutRegleAcademique;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Version de règles de calcul académique d'une année universitaire (voir RegleAcademiqueService et
 * App\Support\ParametresAcademiques). Statut et traçabilité : jamais assignables en masse.
 *
 * @property int $id
 * @property int $annee_universitaire_id
 * @property int $version
 * @property string $libelle
 * @property StatutRegleAcademique $statut
 * @property array<string, mixed> $parametres
 * @property string|null $source
 * @property int|null $creee_par
 * @property CarbonImmutable|null $applicable_du
 * @property CarbonImmutable|null $applicable_au
 * @property int|null $soumise_par
 * @property CarbonImmutable|null $soumise_le
 * @property string|null $motif_renvoi
 * @property int|null $approuvee_par
 * @property CarbonImmutable|null $approuvee_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AnneeUniversitaire $anneeUniversitaire
 */
#[Fillable(['libelle', 'parametres', 'source', 'applicable_du', 'applicable_au'])]
class RegleAcademique extends Model
{
    protected $table = 'regles_academiques';

    protected $attributes = ['statut' => 'brouillon'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutRegleAcademique::class,
            'parametres' => 'array',
            'approuvee_le' => 'datetime',
            'soumise_le' => 'datetime',
            'applicable_du' => 'date',
            'applicable_au' => 'date',
        ];
    }

    /**
     * @return BelongsTo<AnneeUniversitaire, $this>
     */
    public function anneeUniversitaire(): BelongsTo
    {
        return $this->belongsTo(AnneeUniversitaire::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creee_par');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approbateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approuvee_par');
    }
}
