<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexClasseRequest;
use App\Http\Resources\ClasseResource;
use App\Models\Classe;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Liste en lecture seule (non paginée : alimente les listes déroulantes et les filtres).
 */
class ClasseController extends Controller
{
    public function index(IndexClasseRequest $request): AnonymousResourceCollection
    {
        $classes = Classe::query()
            ->when($request->filled('actif'), fn ($query) => $query->where('actif', $request->boolean('actif')))
            ->orderBy('code')
            ->get();

        return ClasseResource::collection($classes);
    }
}
