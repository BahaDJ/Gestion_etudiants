<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexEnseignantRequest;
use App\Http\Requests\LierCompteEnseignantRequest;
use App\Http\Resources\EnseignantResource;
use App\Models\Enseignant;
use App\Models\User;
use App\Services\CompteEnseignantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Liste (non paginée : alimente les formulaires de matières et d'affectations) et liaison d'un compte (D09).
 * EnseignantResource n'expose ni e-mail ni horodatages.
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
