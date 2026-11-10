<?php

namespace App\Http\Resources;

use App\Models\Enseignant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Structure publique d'un enseignant tel qu'il apparaît dans une matière :
 * identité et statut uniquement (ni e-mail, ni horodatages).
 *
 * @mixin Enseignant
 */
class EnseignantResource extends JsonResource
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
            'actif' => $this->actif,
        ];
    }
}
