<?php

namespace App\Models;

use App\Enums\AnomalieAcademique;
use App\Enums\StatutCorrection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Correction d'une donnée source (D12). Aucun attribut n'est assignable en masse : seul
 * CorrectionDonneesService écrit ces lignes, et ne les supprime jamais.
 *
 * « valeur_initiale » est la valeur constatée au moment de la proposition (forme canonique de
 * App\Support\ChampsCorrigeables) ; la valeur d'origine de l'import est sur la cible (« valeurs_importees »).
 *
 * @property int $id
 * @property int $programme_id
 * @property string $cible_type « unite » ou « ecue »
 * @property int|null $unite_enseignement_id NULL si l'UE a été supprimée depuis
 * @property int|null $programme_matiere_id NULL si l'ECUE a été supprimé depuis
 * @property string $cible_libelle
 * @property string $champ
 * @property string|null $anomalie
 * @property string|null $valeur_initiale
 * @property string|null $valeur_proposee
 * @property string $motif
 * @property string|null $reference_source
 * @property StatutCorrection $statut
 * @property int|null $propose_par
 * @property int|null $revise_par
 * @property Carbon|null $decide_le
 * @property string|null $motif_decision
 * @property int|null $applique_par
 * @property Carbon|null $applique_le
 * @property string|null $motif_conflit
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Programme $programme
 * @property-read UniteEnseignement|null $unite
 * @property-read ProgrammeMatiere|null $ecue
 * @property-read User|null $proposant
 * @property-read User|null $reviseur
 * @property-read User|null $applicateur
 */
class CorrectionDonnees extends Model
{
    protected $table = 'corrections_donnees';

    protected $guarded = ['*'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['statut' => 'proposee'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutCorrection::class,
            'decide_le' => 'datetime',
            'applique_le' => 'datetime',
        ];
    }

    public function anomalieAcademique(): ?AnomalieAcademique
    {
        return AnomalieAcademique::tryFrom((string) $this->anomalie);
    }

    public function estAutoProposee(User $user): bool
    {
        return $this->propose_par !== null && $this->propose_par === $user->id;
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return BelongsTo<UniteEnseignement, $this>
     */
    public function unite(): BelongsTo
    {
        return $this->belongsTo(UniteEnseignement::class, 'unite_enseignement_id');
    }

    /**
     * @return BelongsTo<ProgrammeMatiere, $this>
     */
    public function ecue(): BelongsTo
    {
        return $this->belongsTo(ProgrammeMatiere::class, 'programme_matiere_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function proposant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'propose_par');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviseur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revise_par');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function applicateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applique_par');
    }
}
