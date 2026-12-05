<?php

namespace App\Models;

use App\Enums\Niveau;
use App\Enums\Permission;
use App\Enums\StatutProgramme;
use Database\Factories\ProgrammeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $specialite_id
 * @property int|null $annee_universitaire_id
 * @property Niveau $niveau
 * @property StatutProgramme $statut
 * @property string|null $reference_import
 * @property string|null $intitule_source
 * @property string|null $source_document
 * @property int|null $programme_source_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Specialite|null $specialite
 * @property-read AnneeUniversitaire|null $anneeUniversitaire
 */
#[Fillable(['specialite_id', 'annee_universitaire_id', 'niveau', 'statut', 'reference_import', 'intitule_source', 'source_document', 'programme_source_id'])]
class Programme extends Model
{
    /** @use HasFactory<ProgrammeFactory> */
    use HasFactory;

    /**
     * Valeur par défaut = « brouillon » : un programme n'est jamais officiel sans validation explicite.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'statut' => 'brouillon',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'niveau' => Niveau::class,
            'statut' => StatutProgramme::class,
        ];
    }

    /**
     * @return BelongsTo<Specialite, $this>
     */
    public function specialite(): BelongsTo
    {
        return $this->belongsTo(Specialite::class);
    }

    /**
     * @return BelongsTo<AnneeUniversitaire, $this>
     */
    public function anneeUniversitaire(): BelongsTo
    {
        return $this->belongsTo(AnneeUniversitaire::class, 'annee_universitaire_id');
    }

    /**
     * @return HasMany<UniteEnseignement, $this>
     */
    public function unites(): HasMany
    {
        return $this->hasMany(UniteEnseignement::class);
    }

    /**
     * @return HasMany<Classe, $this>
     */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    /**
     * @param  Builder<Programme>  $query
     * @return Builder<Programme>
     */
    public function scopeValides(Builder $query): Builder
    {
        return $query->where('statut', StatutProgramme::Valide->value);
    }

    /**
     * Programmes que ce compte peut lire : tous avec « programmes.voir », sinon ceux qu'il coordonne.
     *
     * @param  Builder<Programme>  $query
     * @return Builder<Programme>
     */
    public function scopeVisiblesPar(Builder $query, User $user): Builder
    {
        if ($user->aPermission(Permission::ProgrammesVoir)) {
            return $query;
        }

        if ($user->aPermission(Permission::ProgrammesCoordonner)) {
            return $query->whereIn('id', $user->programmesCoordonnes()->select('programmes.id'));
        }

        return $query->whereRaw('false');
    }

    /**
     * Comptes coordinateurs de ce programme (périmètre RBAC).
     *
     * @return BelongsToMany<User, $this>
     */
    public function coordinateurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'programme_coordinateurs');
    }

    /** Libellé lisible : « L1 · Spécialité · 2025-2026 » (charger specialite et anneeUniversitaire). */
    public function libelleCourt(): string
    {
        return implode(' · ', array_filter([$this->niveau->value, $this->specialite?->intitule, $this->anneeUniversitaire?->libelle]));
    }

    public function estValide(): bool
    {
        return $this->statut === StatutProgramme::Valide;
    }

    /**
     * Programme dont celui-ci est une copie (D01, duplication vers une autre année).
     *
     * @return BelongsTo<Programme, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Programme::class, 'programme_source_id');
    }
}
