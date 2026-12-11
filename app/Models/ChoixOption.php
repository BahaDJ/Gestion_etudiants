<?php

namespace App\Models;

use App\Enums\StatutChoixOption;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Choix d'une UE optionnelle par un étudiant (historique conservé : jamais supprimé).
 *
 * @property int $id
 * @property int $groupe_option_id
 * @property int $etudiant_id
 * @property int $unite_enseignement_id
 * @property StatutChoixOption $statut
 * @property int|null $decide_par
 * @property CarbonImmutable|null $decide_le
 * @property string|null $motif_decision
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read GroupeOption $groupe
 * @property-read Etudiant $etudiant
 * @property-read UniteEnseignement $unite
 */
class ChoixOption extends Model
{
    protected $table = 'choix_options';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['statut' => StatutChoixOption::class, 'decide_le' => 'datetime'];
    }

    /**
     * @return BelongsTo<GroupeOption, $this>
     */
    public function groupe(): BelongsTo
    {
        return $this->belongsTo(GroupeOption::class, 'groupe_option_id');
    }

    /**
     * @return BelongsTo<Etudiant, $this>
     */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    /**
     * @return BelongsTo<UniteEnseignement, $this>
     */
    public function unite(): BelongsTo
    {
        return $this->belongsTo(UniteEnseignement::class, 'unite_enseignement_id');
    }
}
