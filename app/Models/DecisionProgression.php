<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Décision de progression confirmée (admis | redoublement) pour un étudiant et un programme, avec l'évaluation
 * qui la fonde. Une seule active ; une nouvelle confirmation désactive la précédente (conservée).
 * N'inscrit jamais l'étudiant : l'inscription suivante reste une opération de scolarité distincte.
 *
 * @property int $id
 * @property int $etudiant_id
 * @property int $programme_id
 * @property string $statut_evalue
 * @property string $decision
 * @property string|null $motif
 * @property array<string, mixed> $evaluation
 * @property bool $actif
 * @property int|null $confirmee_par
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Etudiant $etudiant
 * @property-read Programme $programme
 */
class DecisionProgression extends Model
{
    protected $table = 'decisions_progression';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['evaluation' => 'array', 'actif' => 'boolean'];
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
}
