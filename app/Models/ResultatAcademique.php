<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Résultat officiel figé (semestre ou année) : écrit uniquement par ResultatsAcademiquesService, jamais modifié
 * ensuite (un recalcul crée une nouvelle ligne et désactive celle-ci). Aucun champ assignable en masse.
 *
 * @property int $id
 * @property int $etudiant_id
 * @property int $programme_id
 * @property string $periode S1…S6 ou ANNEE
 * @property string $session principale | controle
 * @property int $regle_academique_id
 * @property string $statut_calcul
 * @property string $decision
 * @property string|null $moyenne_exacte fraction exacte « num/den »
 * @property numeric-string|null $moyenne valeur publiée (arrondie selon la version de règles)
 * @property array<string, mixed> $detail
 * @property bool $actif
 * @property bool $a_recalculer
 * @property string|null $motif_recalcul
 * @property int|null $remplace_id
 * @property int|null $figee_par
 * @property CarbonImmutable $figee_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Etudiant $etudiant
 * @property-read Programme $programme
 * @property-read RegleAcademique $regleAcademique
 */
class ResultatAcademique extends Model
{
    protected $table = 'resultats_academiques';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'detail' => 'array',
            'actif' => 'boolean',
            'a_recalculer' => 'boolean',
            'figee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Etudiant, $this>
     */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return BelongsTo<RegleAcademique, $this>
     */
    public function regleAcademique(): BelongsTo
    {
        return $this->belongsTo(RegleAcademique::class);
    }
}
