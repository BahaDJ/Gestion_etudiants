<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NoteResource;
use App\Services\StatistiquesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class StatistiquesController extends Controller
{
    public function __construct(private readonly StatistiquesService $statistiques) {}

    public function __invoke(): JsonResponse
    {
        Gate::authorize('voir-statistiques');

        return response()->json(['data' => [
            ...$this->statistiques->tableauDeBord(),
            'notes_recentes' => NoteResource::collection($this->statistiques->notesRecentes())->resolve(),
        ]]);
    }
}
