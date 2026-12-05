<?php

namespace App\Http\Resources;

use App\Models\Inscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Inscription
 */
class InscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'etudiant_id' => $this->etudiant_id,
            'annee_universitaire' => $this->whenLoaded('anneeUniversitaire', fn (): array => ['id' => $this->anneeUniversitaire->id, 'libelle' => $this->anneeUniversitaire->libelle]),
            'classe' => $this->whenLoaded('classe', fn (): array => ['id' => $this->classe->id, 'code' => $this->classe->code, 'nom' => $this->classe->nom]),
            'programme_id' => $this->programme_id,
            'date_debut' => $this->date_debut->toDateString(),
            'date_fin' => $this->date_fin?->toDateString(),
            'statut' => $this->statut->value,
            'motif' => $this->motif,
        ];
    }
}
