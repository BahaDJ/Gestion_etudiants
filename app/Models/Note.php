<?php

namespace App\Models;

use App\Enums\TypeNote;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $etudiant_id
 * @property int $matiere_id
 * @property int|null $programme_matiere_id
 * @property int|null $inscription_id
 * @property int|null $feuille_notes_id Feuille publiée d'origine (jamais assignable en masse).
 * @property numeric-string $valeur
 * @property TypeNote $type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Etudiant $etudiant
 * @property-read Matiere $matiere
 * @property-read ProgrammeMatiere|null $programmeMatiere
 */
#[Fillable(['etudiant_id', 'matiere_id', 'programme_matiere_id', 'inscription_id', 'valeur', 'type'])]
class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'valeur' => 'decimal:2',
            'type' => TypeNote::class,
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
     * @return BelongsTo<Matiere, $this>
     */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /**
     * Configuration académique exacte (programme, coefficient, pondérations) applicable à cette note ;
     * null pour une note historique saisie avant l'introduction des programmes.
     *
     * @return BelongsTo<ProgrammeMatiere, $this>
     */
    public function programmeMatiere(): BelongsTo
    {
        return $this->belongsTo(ProgrammeMatiere::class);
    }

    /**
     * Inscription active au moment de la saisie (D08) ; null pour une note antérieure aux inscriptions.
     *
     * @return BelongsTo<Inscription, $this>
     */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }
}
