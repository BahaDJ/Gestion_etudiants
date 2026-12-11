<?php

namespace App\Models;

use App\Enums\StatutSessionControle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Session de contrôle (rattrapage) d'un semestre d'un programme. Écrite uniquement par SessionControleService.
 *
 * @property int $id
 * @property int $programme_id
 * @property int $semestre
 * @property int $regle_academique_id
 * @property string $libelle
 * @property CarbonImmutable $inscriptions_debut
 * @property CarbonImmutable $inscriptions_fin
 * @property CarbonImmutable|null $examens_debut
 * @property CarbonImmutable|null $examens_fin
 * @property StatutSessionControle $statut
 * @property int|null $creee_par
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Programme $programme
 * @property-read RegleAcademique $regleAcademique
 */
class SessionControle extends Model
{
    protected $table = 'sessions_controle';

    protected $guarded = ['*'];

    protected $attributes = ['statut' => 'preparation'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutSessionControle::class,
            'inscriptions_debut' => 'date',
            'inscriptions_fin' => 'date',
            'examens_debut' => 'date',
            'examens_fin' => 'date',
        ];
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

    /**
     * @return HasMany<InscriptionControle, $this>
     */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(InscriptionControle::class);
    }

    public function periodeInscriptionOuverte(): bool
    {
        return $this->statut === StatutSessionControle::Inscriptions
            && today()->betweenIncluded($this->inscriptions_debut, $this->inscriptions_fin);
    }
}
