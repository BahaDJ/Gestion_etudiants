<?php

namespace App\Models;

use App\Enums\StatutCorrectionNote;
use App\Enums\StatutSaisie;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande de correction d'une saisie publiée. La valeur d'origine est conservée (statut_avant, valeur_avant).
 *
 * @property int $id
 * @property int $saisie_note_id
 * @property StatutSaisie $statut_avant
 * @property numeric-string|null $valeur_avant
 * @property StatutSaisie $statut_propose
 * @property numeric-string|null $valeur_proposee
 * @property string $motif
 * @property int|null $demandee_par
 * @property StatutCorrectionNote $statut
 * @property int|null $decidee_par
 * @property CarbonImmutable|null $decidee_le
 * @property string|null $motif_decision
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SaisieNote $saisie
 * @property-read User|null $demandeur
 * @property-read User|null $decideur
 */
#[Fillable(['saisie_note_id', 'statut_avant', 'valeur_avant', 'statut_propose', 'valeur_proposee', 'motif'])]
class CorrectionNote extends Model
{
    protected $table = 'corrections_notes';

    protected $attributes = ['statut' => 'en_attente'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut_avant' => StatutSaisie::class,
            'valeur_avant' => 'decimal:2',
            'statut_propose' => StatutSaisie::class,
            'valeur_proposee' => 'decimal:2',
            'statut' => StatutCorrectionNote::class,
            'decidee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SaisieNote, $this>
     */
    public function saisie(): BelongsTo
    {
        return $this->belongsTo(SaisieNote::class, 'saisie_note_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandee_par');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidee_par');
    }
}
