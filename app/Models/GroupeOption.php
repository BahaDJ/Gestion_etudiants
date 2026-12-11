<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Groupe d'UE optionnelles d'un semestre : l'étudiant y choisit exactement « nombre_choix » UE.
 * Statut : brouillon | ouvert | ferme. Écrit uniquement par OptionService.
 *
 * @property int $id
 * @property int $programme_id
 * @property int $semestre
 * @property string $libelle
 * @property int $nombre_choix
 * @property CarbonImmutable|null $choix_debut
 * @property CarbonImmutable|null $choix_fin
 * @property string $statut
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Programme $programme
 * @property-read Collection<int, UniteEnseignement> $unites
 */
class GroupeOption extends Model
{
    protected $table = 'groupes_options';

    protected $guarded = ['*'];

    protected $attributes = ['statut' => 'brouillon'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['choix_debut' => 'datetime', 'choix_fin' => 'datetime'];
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return BelongsToMany<UniteEnseignement, $this>
     */
    public function unites(): BelongsToMany
    {
        return $this->belongsToMany(UniteEnseignement::class, 'groupe_option_unites');
    }

    /**
     * @return HasMany<ChoixOption, $this>
     */
    public function choix(): HasMany
    {
        return $this->hasMany(ChoixOption::class);
    }

    public function periodeOuverte(): bool
    {
        return $this->statut === 'ouvert'
            && ($this->choix_debut === null || now()->greaterThanOrEqualTo($this->choix_debut))
            && ($this->choix_fin === null || now()->lessThanOrEqualTo($this->choix_fin));
    }
}
