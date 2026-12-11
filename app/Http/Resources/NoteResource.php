<?php

namespace App\Http\Resources;

use App\Models\Note;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Note */
class NoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'etudiant_id' => $this->etudiant_id,
            'etudiant' => $this->whenLoaded('etudiant', fn (): array => [
                'id' => $this->etudiant->id,
                'nom' => $this->etudiant->nom,
                'prenom' => $this->etudiant->prenom,
            ]),
            'matiere_id' => $this->matiere_id,
            'matiere' => $this->whenLoaded('matiere', fn (): array => [
                'id' => $this->matiere->id,
                'intitule' => $this->matiere->intitule,
            ]),
            // null pour une note du chemin historique (saisie sans programme, décision D11).
            'programme_matiere_id' => $this->programme_matiere_id,
            'valeur' => (float) $this->valeur,
            'type' => $this->type->value,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
