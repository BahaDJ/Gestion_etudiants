<?php

namespace App\Http\Resources;

use App\Models\AffectationEnseignant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AffectationEnseignant
 */
class AffectationEnseignantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'programme_matiere_id' => $this->programme_matiere_id,
            'enseignant_id' => $this->enseignant_id,
            'enseignant' => new EnseignantResource($this->whenLoaded('enseignant')),
            'date_debut' => $this->date_debut->toDateString(),
            'date_fin' => $this->date_fin?->toDateString(),
            // Historique du contrat : « en_cours » = sans date de fin. L'état à la date du jour est « etat ».
            'en_cours' => $this->estEnCours(),
            'etat' => $this->etat()->value,
        ];
    }
}
