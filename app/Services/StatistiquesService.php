<?php

namespace App\Services;

use App\Enums\StatutProgramme;
use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use Illuminate\Database\Eloquent\Collection;

/**
 * Compteurs du tableau de bord : uniquement des agrégats SQL (COUNT / GROUP BY), jamais de
 * chargement de tous les enregistrements en mémoire. Aucune moyenne de classe n'est calculée ici :
 * elle dépend de décisions académiques non tranchées (D03, D04).
 */
class StatistiquesService
{
    private const NOMBRE_DE_CLASSES = 10;

    /**
     * @return array<string, mixed>
     */
    public function tableauDeBord(): array
    {
        $parType = Note::query()
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return [
            'etudiants' => Etudiant::query()->count(),
            'matieres' => Matiere::query()->count(),
            'classes' => [
                'total' => Classe::query()->count(),
                'actives' => Classe::query()->where('actif', true)->count(),
            ],
            'programmes' => [
                'total' => Programme::query()->count(),
                'valides' => Programme::query()->valides()->count(),
            ],
            'notes' => [
                'total' => (int) $parType->sum(),
                'par_type' => collect(TypeNote::values())
                    ->mapWithKeys(fn (string $type): array => [$type => (int) ($parType[$type] ?? 0)])
                    ->all(),
            ],
            // Points demandant une action de l'administration (liens du tableau de bord).
            'a_traiter' => [
                'matieres_sans_coefficient' => Matiere::query()->whereNull('coefficient')->count(),
                'etudiants_sans_note' => Etudiant::query()->doesntHave('notes')->count(),
                'programmes_brouillon' => Programme::query()->where('statut', StatutProgramme::Brouillon->value)->count(),
            ],
            'effectif_par_classe' => Classe::query()
                ->withCount('etudiants')
                ->orderByDesc('etudiants_count')
                ->orderBy('code')
                ->limit(self::NOMBRE_DE_CLASSES)
                ->get()
                ->map(fn (Classe $classe): array => [
                    'classe_id' => $classe->id,
                    'code' => $classe->code,
                    'nom' => $classe->nom,
                    'effectif' => $classe->etudiants_count,
                ])->all(),
        ];
    }

    /**
     * Dernières notes saisies (étudiant et matière chargés).
     *
     * @return Collection<int, Note>
     */
    public function notesRecentes(int $nombre = 5): Collection
    {
        return Note::query()
            ->with(['etudiant', 'matiere'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($nombre)
            ->get();
    }
}
