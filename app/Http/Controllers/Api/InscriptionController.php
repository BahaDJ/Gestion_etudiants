<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatutInscription;
use App\Http\Controllers\Controller;
use App\Http\Requests\CloturerInscriptionRequest;
use App\Http\Requests\StoreInscriptionRequest;
use App\Http\Resources\InscriptionResource;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Services\InscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Historique d'inscription d'un étudiant (D08).
 */
class InscriptionController extends Controller
{
    public function __construct(private readonly InscriptionService $inscriptions) {}

    public function index(Etudiant $etudiant): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [Inscription::class, $etudiant]);

        return InscriptionResource::collection($etudiant->inscriptions()->with(['anneeUniversitaire', 'classe'])->get());
    }

    public function store(StoreInscriptionRequest $request, Etudiant $etudiant): JsonResponse
    {
        /** @var array{classe_id: int, annee_universitaire_id: int, date_debut?: ?string, motif?: ?string} $donnees */
        $donnees = $request->validated();
        $inscription = $this->inscriptions->inscrire($etudiant, $donnees);

        return (new InscriptionResource($inscription->load(['anneeUniversitaire', 'classe'])))->response()->setStatusCode(201);
    }

    public function cloturer(CloturerInscriptionRequest $request, Inscription $inscription): InscriptionResource
    {
        $inscription = $this->inscriptions->cloturer(
            $inscription,
            StatutInscription::from($request->string('statut')->toString()),
            $request->validated('motif'),
        );

        return new InscriptionResource($inscription->load(['anneeUniversitaire', 'classe']));
    }
}
