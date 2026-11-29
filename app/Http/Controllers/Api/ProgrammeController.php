<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexProgrammeRequest;
use App\Http\Resources\ProgrammeResource;
use App\Models\Programme;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Lecture seule du catalogue des programmes (la création et la validation dépendent de décisions
 * académiques en attente : D01, D06). Autorisation portée par ProgrammePolicy.
 */
class ProgrammeController extends Controller
{
    public function index(IndexProgrammeRequest $request): AnonymousResourceCollection
    {
        $filtres = $request->validated();

        $programmes = Programme::query()
            ->with(['specialite', 'anneeUniversitaire'])
            ->withCount('unites')
            ->when(filled($filtres['niveau'] ?? null), fn ($requete) => $requete->where('niveau', $filtres['niveau']))
            ->when(filled($filtres['statut'] ?? null), fn ($requete) => $requete->where('statut', $filtres['statut']))
            ->orderBy('niveau')
            ->orderBy('id')
            ->paginate((int) ($filtres['per_page'] ?? 15))
            ->withQueryString();

        return ProgrammeResource::collection($programmes);
    }

    public function show(Programme $programme): ProgrammeResource
    {
        Gate::authorize('view', $programme);

        $programme->load([
            'specialite',
            'anneeUniversitaire',
            'unites' => fn ($requete) => $requete->orderBy('semestre')->orderBy('code'),
            'unites.matieres.matiere',
            'unites.matieres.regles.composante',
        ]);

        return new ProgrammeResource($programme);
    }
}
