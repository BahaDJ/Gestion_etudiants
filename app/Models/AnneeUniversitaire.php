<?php

namespace App\Models;

use Database\Factories\AnneeUniversitaireFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $libelle
 * @property Carbon $date_debut
 * @property Carbon $date_fin
 * @property bool $actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['libelle', 'date_debut', 'date_fin', 'actif'])]
class AnneeUniversitaire extends Model
{
    /** @use HasFactory<AnneeUniversitaireFactory> */
    use HasFactory;

    protected $table = 'annees_universitaires';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'actif' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Programme, $this>
     */
    public function programmes(): HasMany
    {
        return $this->hasMany(Programme::class, 'annee_universitaire_id');
    }
}
