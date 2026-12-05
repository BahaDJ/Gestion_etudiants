<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatutProgramme;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangerStatutProgrammeRequest;
use App\Http\Requests\DupliquerProgrammeRequest;
use App\Http\Requests\IndexProgrammeRequest;
use App\Http\Resources\JournalAuditResource;
use App\Http\Resources\ProgrammeResource;
use App\Models\Programme;
use App\Services\JournalAuditService;
use App\Services\ProgrammeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Catalogue des programmes, cycle de vie (D17) et duplication vers une année (D01).
 * Autorisation portée par ProgrammePolicy.
 */
class ProgrammeController extends Controller
{
    public function __construct(private readonly ProgrammeService $programmes) {}

    public function index(IndexProgrammeRequest $request): AnonymousResourceCollection
    {
        return ProgrammeResource::collection($this->programmes->paginer($request->validated(), $request->user()));
    }

    public function show(Programme $programme): ProgrammeResource
    {
        Gate::authorize('view', $programme);

        return new ProgrammeResource($this->programmes->charger($programme));
    }

    public function changerStatut(ChangerStatutProgrammeRequest $request, Programme $programme): ProgrammeResource
    {
        $programme = $this->programmes->changerStatut(
            $programme,
            StatutProgramme::from($request->string('statut')->toString()),
            $request->validated('motif'),
        );

        return new ProgrammeResource($programme->load(['specialite', 'anneeUniversitaire']));
    }

    public function dupliquer(DupliquerProgrammeRequest $request, Programme $programme): JsonResponse
    {
        /** @var array{annee_universitaire_id: int, specialite_id?: ?int} $donnees */
        $donnees = $request->validated();
        $copie = $this->programmes->dupliquer($programme, $donnees);

        return (new ProgrammeResource($copie->load(['specialite', 'anneeUniversitaire'])->loadCount('unites')))->response()->setStatusCode(201);
    }

    public function journal(Programme $programme, JournalAuditService $journal): AnonymousResourceCollection
    {
        Gate::authorize('view', $programme);

        return JournalAuditResource::collection($journal->pour($programme));
    }
}
