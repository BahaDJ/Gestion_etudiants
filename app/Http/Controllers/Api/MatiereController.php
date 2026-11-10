<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexMatiereRequest;
use App\Http\Requests\StoreMatiereRequest;
use App\Http\Requests\UpdateMatiereRequest;
use App\Http\Resources\MatiereResource;
use App\Models\Matiere;
use App\Services\MatiereService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Contrôleur fin : l'autorisation est portée par MatierePolicy (Form Requests ou Gate),
 * la logique métier par MatiereService.
 */
class MatiereController extends Controller
{
    public function __construct(private readonly MatiereService $matieres) {}

    public function index(IndexMatiereRequest $request): AnonymousResourceCollection
    {
        return MatiereResource::collection($this->matieres->paginer($request->validated()));
    }

    public function store(StoreMatiereRequest $request): JsonResponse
    {
        $matiere = $this->matieres->creer($request->validated());

        return (new MatiereResource($matiere))->response()->setStatusCode(201);
    }

    public function show(Matiere $matiere): MatiereResource
    {
        Gate::authorize('view', $matiere);

        return new MatiereResource($this->matieres->charger($matiere));
    }

    public function update(UpdateMatiereRequest $request, Matiere $matiere): MatiereResource
    {
        return new MatiereResource($this->matieres->modifier($matiere, $request->validated()));
    }

    public function destroy(Matiere $matiere): JsonResponse
    {
        Gate::authorize('delete', $matiere);

        $this->matieres->supprimer($matiere);

        return response()->json(null, 204);
    }
}
