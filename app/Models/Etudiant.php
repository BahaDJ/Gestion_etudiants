<?php

namespace App\Models;

use App\Enums\StatutInscription;
use Database\Factories\EtudiantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $classe_id
 * @property string $nom
 * @property string $prenom
 * @property string $email
 * @property int|null $user_id Compte lié (jamais assignable en masse) : CompteEtudiantService uniquement.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Classe $classe
 * @property-read User|null $user
 */
#[Fillable(['classe_id', 'nom', 'prenom', 'email'])]
class Etudiant extends Model
{
    /** @use HasFactory<EtudiantFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Classe, $this>
     */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /**
     * Historique d'inscription (D08), du plus récent au plus ancien.
     *
     * @return HasMany<Inscription, $this>
     */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class)->orderByDesc('date_debut')->orderByDesc('id');
    }

    /**
     * @return HasOne<Inscription, $this>
     */
    public function inscriptionActive(): HasOne
    {
        return $this->hasOne(Inscription::class)->where('statut', StatutInscription::Active->value);
    }
}
