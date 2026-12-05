<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangerStatutEnseignantRequest;
use App\Http\Requests\IndexEnseignantRequest;
use App\Http\Requests\LierCompteEnseignantRequest;
use App\Http\Requests\StoreEnseignantRequest;
use App\Http\Requests\UpdateEnseignantRequest;
use App\Http\Resources\EnseignantResource;
use App\Models\Enseignant;
use App\Models\User;
use App\Services\CompteEnseignantService;
use App\Services\EnseignantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Liste (non paginée : alimente les formulaires de matières et d'affectations), gestion des fiches et liaison
 * d'un compte (D09). L'e-mail de la fiche n'apparaît que sur les réponses de gestion (voir EnseignantResource).
 * Aucune suppression : une fiche est désactivée (voir EnseignantService).
 */
class EnseignantController extends Controller
{
    public function index(IndexEnseignantRequest $request): AnonymousResourceCollection
    {
        $enseignants = Enseignant::query()
            ->when($request->filled('actif'), fn ($query) => $query->where('actif', $request->boolean('actif')))
            ->orderBy('nom')
            ->orderBy('prenom')
            ->orderBy('id')
            ->get();

        return EnseignantResource::collection($enseignants);
    }

    public function store(StoreEnseignantRequest $request, EnseignantService $enseignants): JsonResponse
    {
        /** @var array{nom: string, prenom: string, email: string} $donnees */
        $donnees = $request->validated();

        return (new EnseignantResource($enseignants->creer($donnees)))->response()->setStatusCode(201);
    }

    public function show(Enseignant $enseignant, EnseignantService $enseignants): EnseignantResource
    {
        Gate::authorize('view', $enseignant);

        return new EnseignantResource($enseignants->charger($enseignant));
    }

    public function update(UpdateEnseignantRequest $request, Enseignant $enseignant, EnseignantService $enseignants): EnseignantResource
    {
        /** @var array{nom?: string, prenom?: string, email?: string} $donnees */
        $donnees = $request->validated();

        return new EnseignantResource($enseignants->modifier($enseignant, $donnees));
    }

    public function changerStatut(ChangerStatutEnseignantRequest $request, Enseignant $enseignant, EnseignantService $enseignants): EnseignantResource
    {
        return new EnseignantResource($enseignants->changerStatut($enseignant, $request->boolean('actif')));
    }

    public function lierCompte(LierCompteEnseignantRequest $request, Enseignant $enseignant, CompteEnseignantService $comptes): JsonResponse
    {
        $comptes->lier($enseignant, User::query()->findOrFail((int) $request->validated('user_id')));

        return response()->json(['data' => ['enseignant_id' => $enseignant->id, 'compte_lie' => true]]);
    }

    public function delierCompte(Enseignant $enseignant, CompteEnseignantService $comptes): JsonResponse
    {
        Gate::authorize('gererCompte', $enseignant);
        $comptes->delier($enseignant);

        return response()->json(['data' => ['enseignant_id' => $enseignant->id, 'compte_lie' => false]]);
    }
}
