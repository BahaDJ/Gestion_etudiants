<?php

namespace App\Models;

use Database\Factories\MatiereFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Identité réutilisable d'une matière (ECUE). « coefficient » et « enseignant_id » sont des colonnes
 * HISTORIQUES conservées pour l'API existante (null pour les matières issues des fiches officielles) :
 * le coefficient et l'enseignant « de référence » d'une matière vivent désormais dans ProgrammeMatiere
 * et AffectationEnseignant.
 *
 * @property int $id
 * @property string $intitule
 * @property string|null $code
 * @property string|null $description
 * @property bool $actif
 * @property string|null $import_key
 * @property numeric-string|null $coefficient
 * @property int|null $enseignant_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Enseignant|null $enseignant
 */
#[Fillable(['intitule', 'coefficient', 'enseignant_id', 'code', 'description', 'actif', 'import_key'])]
class Matiere extends Model
{
    /** @use HasFactory<MatiereFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'coefficient' => 'decimal:2',
            'actif' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Enseignant, $this>
     */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class);
    }

    /**
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /**
     * Configurations de cette matière dans les différents programmes.
     *
     * @return HasMany<ProgrammeMatiere, $this>
     */
    public function programmeMatieres(): HasMany
    {
        return $this->hasMany(ProgrammeMatiere::class);
    }
}
