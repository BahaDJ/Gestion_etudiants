<?php

namespace App\Http\Resources;

use App\Models\Classe;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Classe
 */
class ClasseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'nom' => $this->nom,
            'actif' => $this->actif,
            'programme_id' => $this->programme_id,
            // Effectifs : présents seulement sur le détail et après une écriture (ClasseService::charger).
            'effectif' => $this->whenCounted('etudiants'),
            'inscriptions_actives' => $this->whenCounted('inscriptions_actives'),
        ];
    }
}
