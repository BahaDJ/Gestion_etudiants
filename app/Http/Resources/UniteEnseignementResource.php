<?php

namespace App\Http\Resources;

use App\Models\UniteEnseignement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UniteEnseignement
 */
class UniteEnseignementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'intitule' => $this->intitule,
            'semestre' => $this->semestre,
            'credits' => $this->credits,
            'coefficient' => ProgrammeMatiereResource::nombre($this->coefficient),
            'optionnelle' => $this->optionnelle,
            'regime' => $this->regime?->value,
            'statut_donnees' => $this->statut_donnees->value,
            'anomalies' => $this->anomalies ?? [],
            'source_document' => $this->source_document,
            'source_section' => $this->source_section,
            'matieres' => ProgrammeMatiereResource::collection($this->whenLoaded('matieres')),
        ];
    }
}
