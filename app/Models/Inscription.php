<?php

namespace App\Models;

use App\Enums\StatutInscription;
use Database\Factories\InscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Inscription d'un étudiant dans une classe pour une année universitaire (D08). Écrite uniquement par
 * App\Services\InscriptionService.
 *
 * @property int $id
 * @property int $etudiant_id
 * @property int $annee_universitaire_id
 * @property int $classe_id
 * @property int|null $programme_id
 * @property Carbon $date_debut
 * @property Carbon|null $date_fin
 * @property StatutInscription $statut
 * @property string|null $motif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Etudiant $etudiant
 * @property-read AnneeUniversitaire $anneeUniversitaire
 * @property-read Classe $classe
 * @property-read Programme|null $programme
 */
#[Fillable(['etudiant_id', 'annee_universitaire_id', 'classe_id', 'programme_id', 'date_debut', 'date_fin', 'statut', 'motif'])]
class Inscription extends Model
{
    /** @use HasFactory<InscriptionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'statut' => StatutInscription::class,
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
     * @return BelongsTo<AnneeUniversitaire, $this>
     */
    public function anneeUniversitaire(): BelongsTo
    {
        return $this->belongsTo(AnneeUniversitaire::class);
    }

    /**
     * @return BelongsTo<Classe, $this>
     */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }
}
