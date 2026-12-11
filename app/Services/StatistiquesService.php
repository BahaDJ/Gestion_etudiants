<?php

namespace App\Services;

use App\Enums\StatutCapitalisation;
use App\Enums\StatutChoixOption;
use App\Enums\StatutProgramme;
use App\Enums\StatutRegleAcademique;
use App\Enums\StatutSessionControle;
use App\Enums\TypeNote;
use App\Models\ChoixOption;
use App\Models\Classe;
use App\Models\DecisionProgression;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\RegleAcademique;
use App\Models\ResultatAcademique;
use App\Models\SessionControle;
use App\Models\UeCapitalisee;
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
     * Compteurs des circuits académiques en attente (règles, résultats, contrôle, capitalisations, options, progression).
     *
     * @return array{regles_soumises: int, resultats_a_recalculer: int, sessions_controle_ouvertes: int, capitalisations_proposees: int, choix_options_en_attente: int, decisions_progression: int}
     */
    public function fluxAcademiques(): array
    {
        return [
            'regles_soumises' => RegleAcademique::query()->where('statut', StatutRegleAcademique::Soumise->value)->count(),
            'resultats_a_recalculer' => ResultatAcademique::query()->where('actif', true)->where('a_recalculer', true)->count(),
            'sessions_controle_ouvertes' => SessionControle::query()->whereIn('statut', [StatutSessionControle::Inscriptions->value, StatutSessionControle::Examens->value])->count(),
            'capitalisations_proposees' => UeCapitalisee::query()->where('statut', StatutCapitalisation::Proposee->value)->count(),
            'choix_options_en_attente' => ChoixOption::query()->where('statut', StatutChoixOption::Soumis->value)->count(),
            'decisions_progression' => DecisionProgression::query()->where('actif', true)->count(),
        ];
    }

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
