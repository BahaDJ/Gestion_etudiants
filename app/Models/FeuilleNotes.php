<?php

namespace App\Models;

use App\Enums\StatutFeuille;
use App\Enums\TypeNote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feuille de notes : une évaluation d'une matière de programme et son cycle de vie (StatutFeuille).
 * Le statut et les champs de traçabilité ne sont jamais assignables en masse : FeuilleNotesService uniquement.
 *
 * @property int $id
 * @property int $programme_matiere_id
 * @property int|null $session_controle_id session de contrôle (null : session principale)
 * @property TypeNote $type
 * @property string $libelle
 * @property StatutFeuille $statut
 * @property int|null $creee_par
 * @property int|null $soumise_par
 * @property CarbonImmutable|null $soumise_le
 * @property int|null $revue_par
 * @property int|null $approuvee_par
 * @property CarbonImmutable|null $approuvee_le
 * @property int|null $publiee_par
 * @property CarbonImmutable|null $publiee_le
 * @property int|null $verrouillee_par
 * @property CarbonImmutable|null $verrouillee_le
 * @property string|null $motif_renvoi
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ProgrammeMatiere $programmeMatiere
 * @property-read int|null $saisies_count
 */
#[Fillable(['programme_matiere_id', 'type', 'libelle'])]
class FeuilleNotes extends Model
{
    protected $table = 'feuilles_notes';

    protected $attributes = ['statut' => 'brouillon'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TypeNote::class,
            'statut' => StatutFeuille::class,
            'soumise_le' => 'datetime',
            'approuvee_le' => 'datetime',
            'publiee_le' => 'datetime',
            'verrouillee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SessionControle, $this>
     */
    public function sessionControle(): BelongsTo
    {
        return $this->belongsTo(SessionControle::class);
    }

    /**
     * @return BelongsTo<ProgrammeMatiere, $this>
     */
    public function programmeMatiere(): BelongsTo
    {
        return $this->belongsTo(ProgrammeMatiere::class);
    }

    /**
     * @return HasMany<SaisieNote, $this>
     */
    public function saisies(): HasMany
    {
        return $this->hasMany(SaisieNote::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteurSoumission(): BelongsTo
    {
        return $this->belongsTo(User::class, 'soumise_par');
    }
}
