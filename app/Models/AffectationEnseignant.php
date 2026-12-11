<?php

namespace App\Models;

use App\Enums\EtatAffectation;
use Carbon\CarbonInterface;
use Database\Factories\AffectationEnseignantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Affectation d'un enseignant à une configuration de matière sur une période (date_fin NULL = en cours).
 *
 * @property int $id
 * @property int $programme_matiere_id
 * @property int $enseignant_id
 * @property Carbon $date_debut
 * @property Carbon|null $date_fin
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ProgrammeMatiere $programmeMatiere
 * @property-read Enseignant $enseignant
 */
#[Fillable(['programme_matiere_id', 'enseignant_id', 'date_debut', 'date_fin'])]
class AffectationEnseignant extends Model
{
    /** @use HasFactory<AffectationEnseignantFactory> */
    use HasFactory;

    protected $table = 'affectations_enseignants';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
        ];
    }

    /**
     * @return BelongsTo<ProgrammeMatiere, $this>
     */
    public function programmeMatiere(): BelongsTo
    {
        return $this->belongsTo(ProgrammeMatiere::class);
    }

    /**
     * @return BelongsTo<Enseignant, $this>
     */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class);
    }

    /**
     * Sans date de fin (« ouverte »), qu'elle ait commencé ou non. Pour l'état à une date, voir etat().
     */
    public function estEnCours(): bool
    {
        return $this->date_fin === null;
    }

    public function etat(?CarbonInterface $date = null): EtatAffectation
    {
        $jour = ($date ?? today())->toDateString();

        return match (true) {
            $this->date_debut->toDateString() > $jour => EtatAffectation::AVenir,
            $this->date_fin !== null && $this->date_fin->toDateString() < $jour => EtatAffectation::Terminee,
            default => EtatAffectation::EnCours,
        };
    }
}
