<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Type de composante d'évaluation (valeur contrôlée stockée en base : voir la migration).
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property bool $actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'libelle', 'actif'])]
class ComposanteEvaluation extends Model
{
    public const CONTROLE_CONTINU = 'CONTROLE_CONTINU';

    public const EXAMEN_FINAL = 'EXAMEN_FINAL';

    protected $table = 'composantes_evaluation';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
        ];
    }
}
