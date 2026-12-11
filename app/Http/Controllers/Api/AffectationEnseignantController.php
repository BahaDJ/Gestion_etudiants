<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RemplacerAffectationRequest;
use App\Http\Requests\StoreAffectationRequest;
use App\Http\Resources\AffectationEnseignantResource;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\ProgrammeMatiere;
use App\Services\AffectationEnseignantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Contrôleur fin : autorisation par politique, règles métier dans AffectationEnseignantService.
 */
class AffectationEnseignantController extends Controller
{
    public function __construct(private readonly AffectationEnseignantService $affectations) {}

    public function index(ProgrammeMatiere $programmeMatiere): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', AffectationEnseignant::class);

        return AffectationEnseignantResource::collection($this->affectations->historique($programmeMatiere));
    }

    public function store(StoreAffectationRequest $request, ProgrammeMatiere $programmeMatiere): JsonResponse
    {
        $donnees = $request->validated();

        $affectation = $this->affectations->affecter(
            $programmeMatiere,
            Enseignant::query()->findOrFail((int) $donnees['enseignant_id']),
            $donnees['date_debut'],
            $donnees['date_fin'] ?? null,
        );

        return (new AffectationEnseignantResource($affectation->load('enseignant')))->response()->setStatusCode(201);
    }

    public function remplacer(RemplacerAffectationRequest $request, AffectationEnseignant $affectation): JsonResponse
    {
        $donnees = $request->validated();

        $nouvelle = $this->affectations->remplacer(
            $affectation,
            Enseignant::query()->findOrFail((int) $donnees['enseignant_id']),
            $donnees['date_effet'],
        );

        return (new AffectationEnseignantResource($nouvelle->load('enseignant')))->response()->setStatusCode(201);
    }
}
