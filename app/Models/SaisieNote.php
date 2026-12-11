<?php

namespace App\Models;

use App\Enums\StatutSaisie;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Saisie d'un étudiant sur une feuille de notes (copie de travail ; officielle une fois la feuille publiée).
 *
 * @property int $id
 * @property int $feuille_notes_id
 * @property int $etudiant_id
 * @property StatutSaisie $statut
 * @property numeric-string|null $valeur
 * @property int|null $classe_id_soumission classe de l'étudiant à la soumission (D-GOV-03)
 * @property int|null $inscription_id_soumission inscription active à la soumission (D-GOV-03)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read FeuilleNotes $feuille
 * @property-read Etudiant $etudiant
 */
#[Fillable(['feuille_notes_id', 'etudiant_id', 'statut', 'valeur'])]
class SaisieNote extends Model
{
    protected $table = 'saisies_notes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutSaisie::class,
            'valeur' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<FeuilleNotes, $this>
     */
    public function feuille(): BelongsTo
    {
        return $this->belongsTo(FeuilleNotes::class, 'feuille_notes_id');
    }

    /**
     * @return BelongsTo<Etudiant, $this>
     */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    /**
     * @return HasMany<CorrectionNote, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(CorrectionNote::class)->orderByDesc('id');
    }
}
