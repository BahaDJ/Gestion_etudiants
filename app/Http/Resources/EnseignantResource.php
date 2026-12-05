<?php

namespace App\Http\Resources;

use App\Models\Enseignant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Structure d'un enseignant tel qu'il apparaît dans une matière : identité et statut (ni e-mail, ni horodatages).
 * Les réponses de gestion d'une fiche (détail, création, modification, statut) ajoutent l'e-mail de la fiche,
 * le fait qu'un compte soit lié (jamais l'identité du compte) et les compteurs d'affectations.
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
            'email' => $this->when($this->estReponseDeGestion($request), fn (): string => $this->email),
            'compte_lie' => $this->when($this->estReponseDeGestion($request), fn (): bool => $this->user_id !== null),
            'matieres' => $this->whenCounted('matieres'),
            'affectations_en_cours' => $this->whenCounted('affectations_en_cours'),
        ];
    }

    private function estReponseDeGestion(Request $request): bool
    {
        return $request->routeIs('api.enseignants.show', 'api.enseignants.store', 'api.enseignants.update', 'api.enseignants.statut');
    }
}
