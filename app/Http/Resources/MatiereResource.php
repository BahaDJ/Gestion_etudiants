<?php

namespace App\Http\Resources;

use App\Models\Matiere;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Structure publique d'une matière. Le coefficient est exposé comme nombre ;
 * seul le nombre de notes est fourni (jamais les notes elles-mêmes).
 *
 * @mixin Matiere
 */
class MatiereResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'intitule' => $this->intitule,
            // Colonne historique : null pour une matière issue des fiches officielles (jamais 0).
            'coefficient' => $this->coefficient === null ? null : (float) $this->coefficient,
            'enseignant_id' => $this->enseignant_id,
            // null pour une matière sans enseignant historique (matière issue des fiches officielles).
            'enseignant' => $this->whenLoaded('enseignant', fn (): EnseignantResource => new EnseignantResource($this->enseignant)),
            'notes_count' => $this->whenCounted('notes'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
