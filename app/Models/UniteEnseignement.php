<?php

namespace App\Models;

use App\Enums\RegimeEvaluation;
use App\Enums\StatutDonnees;
use Database\Factories\UniteEnseignementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $programme_id
 * @property string $code
 * @property string $intitule
 * @property int $semestre
 * @property int|null $credits
 * @property numeric-string|null $coefficient
 * @property bool $optionnelle
 * @property RegimeEvaluation|null $regime
 * @property StatutDonnees $statut_donnees
 * @property list<string>|null $anomalies
 * @property string|null $source_document
 * @property string|null $source_section
 * @property array<string, string|null>|null $valeurs_importees Instantané écrit par l'import, jamais modifié (D12).
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Programme $programme
 */
#[Fillable(['programme_id', 'code', 'intitule', 'semestre', 'credits', 'coefficient', 'optionnelle', 'regime', 'statut_donnees', 'anomalies', 'source_document', 'source_section', 'valeurs_importees'])]
class UniteEnseignement extends Model
{
    /** @use HasFactory<UniteEnseignementFactory> */
    use HasFactory;

    protected $table = 'unites_enseignement';

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'semestre' => 'integer',
            'credits' => 'integer',
            'coefficient' => 'decimal:2',
            'optionnelle' => 'boolean',
            'regime' => RegimeEvaluation::class,
            'statut_donnees' => StatutDonnees::class,
            'anomalies' => 'array',
            'valeurs_importees' => 'array',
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
     * @return HasMany<ProgrammeMatiere, $this>
     */
    public function matieres(): HasMany
    {
        return $this->hasMany(ProgrammeMatiere::class, 'unite_enseignement_id')->orderBy('ordre');
    }

    /**
     * Groupe d'options (au plus un, index unique) d'une UE optionnelle.
     *
     * @return BelongsToMany<GroupeOption, $this>
     */
    public function groupesOptions(): BelongsToMany
    {
        return $this->belongsToMany(GroupeOption::class, 'groupe_option_unites');
    }
}
