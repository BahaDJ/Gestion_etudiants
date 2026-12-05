<?php

namespace App\Models;

use App\Enums\RegimeEvaluation;
use App\Enums\StatutDonnees;
use App\Enums\StatutEvaluation;
use Database\Factories\ProgrammeMatiereFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Configuration d'un ECUE (matière) dans une UE d'un programme.
 * Toute valeur NULL signifie « inconnue » (jamais zéro).
 *
 * @property int $id
 * @property int $unite_enseignement_id
 * @property int $matiere_id
 * @property int $ordre
 * @property string|null $code_ecue
 * @property string|null $code_ecue_annexe
 * @property string|null $intitule_annexe
 * @property numeric-string|null $heures_cours
 * @property numeric-string|null $heures_td
 * @property numeric-string|null $heures_tp
 * @property numeric-string|null $heures_autres
 * @property int|null $credits
 * @property numeric-string|null $coefficient
 * @property RegimeEvaluation|null $regime
 * @property StatutEvaluation $evaluation_statut
 * @property StatutDonnees $statut_donnees
 * @property list<string>|null $anomalies
 * @property string|null $source_document
 * @property string|null $source_section
 * @property array<string, string|null>|null $valeurs_importees Instantané écrit par l'import, jamais modifié (D12).
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UniteEnseignement $unite
 * @property-read Matiere $matiere
 */
#[Fillable([
    'unite_enseignement_id', 'matiere_id', 'ordre', 'code_ecue', 'code_ecue_annexe', 'intitule_annexe',
    'heures_cours', 'heures_td', 'heures_tp', 'heures_autres', 'credits', 'coefficient', 'regime',
    'evaluation_statut', 'statut_donnees', 'anomalies', 'source_document', 'source_section', 'valeurs_importees',
])]
class ProgrammeMatiere extends Model
{
    /** @use HasFactory<ProgrammeMatiereFactory> */
    use HasFactory;

    protected $table = 'programme_matieres';

    /**
     * Par défaut aucune évaluation n'est connue : le calcul de moyenne reste indisponible.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'evaluation_statut' => 'absent',
        'statut_donnees' => 'verifie',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'heures_cours' => 'decimal:2',
            'heures_td' => 'decimal:2',
            'heures_tp' => 'decimal:2',
            'heures_autres' => 'decimal:2',
            'credits' => 'integer',
            'coefficient' => 'decimal:2',
            'regime' => RegimeEvaluation::class,
            'evaluation_statut' => StatutEvaluation::class,
            'statut_donnees' => StatutDonnees::class,
            'anomalies' => 'array',
            'valeurs_importees' => 'array',
        ];
    }

    /**
     * @return BelongsTo<UniteEnseignement, $this>
     */
    public function unite(): BelongsTo
    {
        return $this->belongsTo(UniteEnseignement::class, 'unite_enseignement_id');
    }

    /**
     * @return BelongsTo<Matiere, $this>
     */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /**
     * @return HasMany<RegleEvaluation, $this>
     */
    public function regles(): HasMany
    {
        return $this->hasMany(RegleEvaluation::class, 'programme_matiere_id')->orderBy('id');
    }

    /**
     * @return HasMany<AffectationEnseignant, $this>
     */
    public function affectations(): HasMany
    {
        return $this->hasMany(AffectationEnseignant::class, 'programme_matiere_id')->orderBy('date_debut');
    }

    /**
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'programme_matiere_id');
    }
}
