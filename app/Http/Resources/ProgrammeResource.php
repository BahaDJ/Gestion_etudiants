<?php

namespace App\Http\Resources;

use App\Models\Programme;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Structure d'un programme. « statut » vaut « brouillon » pour les données importées des fiches :
 * un brouillon n'est jamais un programme officiel. L'identifiant interne d'import n'est pas exposé.
 *
 * @mixin Programme
 */
class ProgrammeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'niveau' => $this->niveau->value,
            'statut' => $this->statut->value,
            'specialite' => $this->whenLoaded('specialite', fn (): ?array => $this->specialite === null ? null : [
                'id' => $this->specialite->id,
                'code' => $this->specialite->code,
                'intitule' => $this->specialite->intitule,
            ]),
            'annee_universitaire' => $this->whenLoaded('anneeUniversitaire', fn (): ?array => $this->anneeUniversitaire === null ? null : [
                'id' => $this->anneeUniversitaire->id,
                'libelle' => $this->anneeUniversitaire->libelle,
            ]),
            'intitule_source' => $this->intitule_source,
            'source_document' => $this->source_document,
            'unites_count' => $this->whenCounted('unites'),
            'unites' => UniteEnseignementResource::collection($this->whenLoaded('unites')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
