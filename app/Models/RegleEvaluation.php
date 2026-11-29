<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $programme_matiere_id
 * @property int $composante_evaluation_id
 * @property numeric-string $poids
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ProgrammeMatiere $programmeMatiere
 * @property-read ComposanteEvaluation $composante
 */
#[Fillable(['programme_matiere_id', 'composante_evaluation_id', 'poids'])]
class RegleEvaluation extends Model
{
    protected $table = 'regles_evaluation';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'poids' => 'decimal:2',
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
     * @return BelongsTo<ComposanteEvaluation, $this>
     */
    public function composante(): BelongsTo
    {
        return $this->belongsTo(ComposanteEvaluation::class, 'composante_evaluation_id');
    }
}
