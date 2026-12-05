<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexNoteRequest;
use App\Http\Requests\StoreNoteRequest;
use App\Http\Requests\UpdateNoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Etudiant;
use App\Models\Note;
use App\Services\NoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Contrôleur fin : autorisation par NotePolicy, règles métier dans NoteService.
 */
class NoteController extends Controller
{
    public function __construct(private readonly NoteService $notes) {}

    public function index(IndexNoteRequest $request): AnonymousResourceCollection
    {
        return NoteResource::collection($this->notes->paginer($request->validated()));
    }

    /**
     * GET /api/etudiants/{etudiant}/notes : mêmes filtres et pagination, étudiant imposé par l'URL.
     */
    public function parEtudiant(IndexNoteRequest $request, Etudiant $etudiant): AnonymousResourceCollection
    {
        return NoteResource::collection(
            $this->notes->paginer([...$request->validated(), 'etudiant_id' => $etudiant->getKey()])
        );
    }

    public function store(StoreNoteRequest $request): JsonResponse
    {
        $note = $this->notes->creer($request->validated());

        return (new NoteResource($note))->response()->setStatusCode(201);
    }

    public function show(Note $note): NoteResource
    {
        Gate::authorize('view', $note);

        return new NoteResource($note->load(['etudiant', 'matiere']));
    }

    public function update(UpdateNoteRequest $request, Note $note): NoteResource
    {
        return new NoteResource($this->notes->modifier($note, $request->validated()));
    }

    public function destroy(Note $note): JsonResponse
    {
        Gate::authorize('delete', $note);

        $this->notes->supprimer($note);

        return response()->json(null, 204);
    }
}
