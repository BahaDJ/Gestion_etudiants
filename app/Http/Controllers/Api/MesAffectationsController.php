<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AffectationEnseignantResource;
use App\Models\AffectationEnseignant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Affectations de l'enseignant connecté (D09). L'enseignant est toujours déduit du compte connecté,
 * jamais d'un paramètre : aucun enseignant ne peut lire les affectations d'un autre.
 */
class MesAffectationsController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $enseignant = $request->user()?->enseignant;

        abort_if($enseignant === null || ! $enseignant->actif, 403, 'Aucune fiche enseignant active n\'est liée à ce compte.');

        $affectations = AffectationEnseignant::query()
            ->where('enseignant_id', $enseignant->id)
            ->orderByDesc('date_debut')
            ->orderByDesc('id')
            ->get();

        return AffectationEnseignantResource::collection($affectations);
    }
}
