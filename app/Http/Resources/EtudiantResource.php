<?php

namespace App\Http\Resources;

use App\Models\Etudiant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Structure publique d'un dossier étudiant (aucune donnée de compte ni champ interne).
 *
 * @mixin Etudiant
 */
class EtudiantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'prenom' => $this->prenom,
            'email' => $this->email,
            'classe_id' => $this->classe_id,
            'classe' => new ClasseResource($this->whenLoaded('classe')),
            'notes_count' => $this->whenCounted('notes'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
