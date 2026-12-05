<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangerStatutClasseRequest;
use App\Http\Requests\IndexClasseRequest;
use App\Http\Requests\StoreClasseRequest;
use App\Http\Requests\UpdateClasseRequest;
use App\Http\Resources\ClasseResource;
use App\Models\Classe;
use App\Services\ClasseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Classes. La liste reste non paginée (elle alimente les listes déroulantes et les filtres).
 * Aucune suppression : une classe est archivée (voir ClasseService).
 */
class ClasseController extends Controller
{
    public function __construct(private readonly ClasseService $classes) {}

    public function index(IndexClasseRequest $request): AnonymousResourceCollection
    {
        $classes = Classe::query()
            ->when($request->filled('actif'), fn ($query) => $query->where('actif', $request->boolean('actif')))
            ->orderBy('code')
            ->get();

        return ClasseResource::collection($classes);
    }

    public function store(StoreClasseRequest $request): JsonResponse
    {
        /** @var array{code: string, nom: string, programme_id?: int|string|null} $donnees */
        $donnees = $request->validated();

        return (new ClasseResource($this->classes->creer($donnees)))->response()->setStatusCode(201);
    }

    public function show(Classe $classe): ClasseResource
    {
        Gate::authorize('view', $classe);

        return new ClasseResource($this->classes->charger($classe));
    }

    public function update(UpdateClasseRequest $request, Classe $classe): ClasseResource
    {
        /** @var array{code?: string, nom?: string, programme_id?: int|string|null} $donnees */
        $donnees = $request->validated();

        return new ClasseResource($this->classes->modifier($classe, $donnees));
    }

    public function changerStatut(ChangerStatutClasseRequest $request, Classe $classe): ClasseResource
    {
        return new ClasseResource($this->classes->changerStatut($classe, $request->boolean('actif')));
    }
}
