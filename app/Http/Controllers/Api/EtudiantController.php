<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexEtudiantRequest;
use App\Http\Requests\StoreEtudiantRequest;
use App\Http\Requests\UpdateEtudiantRequest;
use App\Http\Resources\EtudiantResource;
use App\Models\Etudiant;
use App\Services\EtudiantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Contrôleur fin : l'autorisation est portée par EtudiantPolicy (Form Requests ou Gate),
 * la logique métier par EtudiantService.
 */
class EtudiantController extends Controller
{
    public function __construct(private readonly EtudiantService $etudiants) {}

    public function index(IndexEtudiantRequest $request): AnonymousResourceCollection
    {
        return EtudiantResource::collection($this->etudiants->paginer($request->validated()));
    }

    public function store(StoreEtudiantRequest $request): JsonResponse
    {
        $etudiant = $this->etudiants->creer($request->validated());

        return (new EtudiantResource($etudiant))->response()->setStatusCode(201);
    }

    public function show(Etudiant $etudiant): EtudiantResource
    {
        Gate::authorize('view', $etudiant);

        return new EtudiantResource($this->etudiants->charger($etudiant));
    }

    public function update(UpdateEtudiantRequest $request, Etudiant $etudiant): EtudiantResource
    {
        return new EtudiantResource($this->etudiants->modifier($etudiant, $request->validated()));
    }

    public function destroy(Etudiant $etudiant): JsonResponse
    {
        Gate::authorize('delete', $etudiant);

        $this->etudiants->supprimer($etudiant);

        return response()->json(null, 204);
    }
}
