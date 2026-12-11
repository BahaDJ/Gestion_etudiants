<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inscription d'un étudiant à l'épreuve de contrôle d'un ECUE. Statut : inscrite | annulee (jamais supprimée).
 *
 * @property int $id
 * @property int $session_controle_id
 * @property int $etudiant_id
 * @property int $programme_matiere_id
 * @property string $statut
 * @property array<string, mixed> $eligibilite
 * @property string|null $motif
 * @property int|null $inscrite_par
 * @property int|null $annulee_par
 * @property CarbonImmutable|null $annulee_le
 * @property string|null $motif_annulation
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SessionControle $session
 * @property-read Etudiant $etudiant
 * @property-read ProgrammeMatiere $programmeMatiere
 */
class InscriptionControle extends Model
{
    public const INSCRITE = 'inscrite';

    public const ANNULEE = 'annulee';

    protected $table = 'inscriptions_controle';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['eligibilite' => 'array', 'annulee_le' => 'datetime'];
    }

    /**
     * @return BelongsTo<SessionControle, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(SessionControle::class, 'session_controle_id');
    }

    /**
     * @return BelongsTo<Etudiant, $this>
     */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    /**
     * @return BelongsTo<ProgrammeMatiere, $this>
     */
    public function programmeMatiere(): BelongsTo
    {
        return $this->belongsTo(ProgrammeMatiere::class);
    }
}
