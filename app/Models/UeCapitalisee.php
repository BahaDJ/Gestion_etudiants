<?php

namespace App\Models;

use App\Enums\StatutCapitalisation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * UE capitalisée : résultat d'UE acquis (contexte d'origine figé) reconnu explicitement pour une UE du programme
 * suivi ensuite. Écrite uniquement par CapitalisationService ; jamais supprimée (rejet, révocation).
 *
 * @property int $id
 * @property int $etudiant_id
 * @property int $unite_enseignement_id
 * @property int $resultat_academique_id
 * @property int|null $annee_universitaire_id
 * @property string $code_ue
 * @property string $intitule_ue
 * @property int|null $credits
 * @property numeric-string|null $coefficient
 * @property string $moyenne_exacte
 * @property numeric-string $moyenne
 * @property string $decision
 * @property int $ue_reconnue_id
 * @property StatutCapitalisation $statut
 * @property string $motif
 * @property int|null $proposee_par
 * @property int|null $decidee_par
 * @property CarbonImmutable|null $decidee_le
 * @property string|null $motif_decision
 * @property int|null $revoquee_par
 * @property CarbonImmutable|null $revoquee_le
 * @property string|null $motif_revocation
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Etudiant $etudiant
 * @property-read UniteEnseignement $uniteSource
 * @property-read UniteEnseignement $ueReconnue
 * @property-read AnneeUniversitaire|null $anneeUniversitaire
 */
class UeCapitalisee extends Model
{
    protected $table = 'ue_capitalisees';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['statut' => StatutCapitalisation::class, 'decidee_le' => 'datetime', 'revoquee_le' => 'datetime'];
    }

    /**
     * @return BelongsTo<Etudiant, $this>
     */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    /**
     * @return BelongsTo<UniteEnseignement, $this>
     */
    public function uniteSource(): BelongsTo
    {
        return $this->belongsTo(UniteEnseignement::class, 'unite_enseignement_id');
    }

    /**
     * @return BelongsTo<UniteEnseignement, $this>
     */
    public function ueReconnue(): BelongsTo
    {
        return $this->belongsTo(UniteEnseignement::class, 'ue_reconnue_id');
    }

    /**
     * @return BelongsTo<AnneeUniversitaire, $this>
     */
    public function anneeUniversitaire(): BelongsTo
    {
        return $this->belongsTo(AnneeUniversitaire::class);
    }
}
