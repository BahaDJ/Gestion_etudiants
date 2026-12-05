<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EtudiantResource;
use App\Models\Etudiant;
use App\Models\Note;
use App\Services\ResultatEtudiantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * GET /api/etudiants/{etudiant}/moyenne : notes par matière, moyenne générale pondérée, mention
 * et statut, calculés exclusivement par ResultatEtudiantService.
 */
class ResultatEtudiantController extends Controller
{
    public function __construct(private readonly ResultatEtudiantService $resultats) {}

    public function __invoke(Etudiant $etudiant): JsonResponse
    {
        Gate::authorize('view', $etudiant);
        // Les résultats exposent des notes : la lecture du dossier ne suffit pas.
        Gate::authorize('viewAny', Note::class);

        return response()->json(['data' => [
            'etudiant' => (new EtudiantResource($etudiant->load('classe')))->resolve(),
            ...$this->resultats->pour($etudiant),
        ]]);
    }
}
