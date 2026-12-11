<?php

namespace App\Services;

use App\Enums\StatutEvaluation;
use App\Exceptions\ConflitAcademiqueException;
use App\Models\ComposanteEvaluation;
use App\Models\ProgrammeMatiere;
use App\Models\RegleEvaluation;
use App\Support\Centiemes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configuration des pondérations d'évaluation d'une matière d'un programme.
 *
 * Seule une configuration « vérifiée » dont le total vaut exactement 100 est utilisable pour le calcul
 * d'une moyenne d'ECUE. Les configurations incomplètes ou non confirmées peuvent être enregistrées
 * (pour conserver ce que disent les documents) mais ne sont jamais calculables.
 */
class RegleEvaluationService
{
    /** 100,00 exprimé en centièmes. */
    public const TOTAL_ATTENDU = 10000;

    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * Remplace l'ensemble des pondérations de la matière (opération atomique).
     *
     * @param  array<string, string|int|float>  $poidsParComposante  code de composante => poids (ex. ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70])
     *
     * @throws ValidationException
     * @throws ConflitAcademiqueException
     */
    public function definir(
        ProgrammeMatiere $programmeMatiere,
        array $poidsParComposante,
        StatutEvaluation $statut = StatutEvaluation::Verifie,
    ): ProgrammeMatiere {
        $centiemes = $this->valider($poidsParComposante, $statut);
        app(ProgrammeService::class)->verifierStructureModifiable($programmeMatiere->unite->programme);

        return DB::transaction(function () use ($programmeMatiere, $centiemes, $statut): ProgrammeMatiere {
            // Verrou : sérialise les modifications concurrentes de la même configuration.
            $verrouillee = ProgrammeMatiere::query()->whereKey($programmeMatiere->getKey())->lockForUpdate()->firstOrFail();

            $nombreDeNotes = $verrouillee->notes()->count();

            if ($nombreDeNotes > 0) {
                throw ConflitAcademiqueException::configurationVerrouillee($nombreDeNotes);
            }

            RegleEvaluation::query()->where('programme_matiere_id', $verrouillee->getKey())->delete();

            $composantes = ComposanteEvaluation::query()->whereIn('code', array_keys($centiemes))->pluck('id', 'code');

            foreach ($centiemes as $code => $poids) {
                RegleEvaluation::query()->create([
                    'programme_matiere_id' => $verrouillee->getKey(),
                    'composante_evaluation_id' => $composantes[$code],
                    'poids' => Centiemes::formater($poids, 2),
                ]);
            }

            $verrouillee->update(['evaluation_statut' => $statut]);

            // D15 : l'approbation des pondérations est une action journalisée, visible dans le journal du programme.
            $this->journal->enregistrer('programme.ponderations_definies', $programmeMatiere->unite->programme, [
                'programme_matiere_id' => $verrouillee->getKey(),
                'matiere' => $programmeMatiere->matiere->intitule,
                'statut' => $statut->value,
                'poids' => array_map(static fn (int $poids): string => Centiemes::formater($poids, 2), $centiemes),
            ]);

            return $verrouillee->load('regles.composante');
        });
    }

    /**
     * Une matière est calculable si sa configuration est « vérifiée » ET que ses poids totalisent 100.
     * Le total est revérifié ici (et non seulement à l'écriture) pour résister à une modification directe.
     */
    public function estCalculable(ProgrammeMatiere $programmeMatiere): bool
    {
        if ($programmeMatiere->evaluation_statut !== StatutEvaluation::Verifie) {
            return false;
        }

        $regles = $programmeMatiere->regles()->get();

        if ($regles->isEmpty()) {
            return false;
        }

        $total = 0;

        foreach ($regles as $regle) {
            $poids = Centiemes::depuis((string) $regle->poids);

            if ($poids === null || $poids <= 0 || $poids > self::TOTAL_ATTENDU) {
                return false;
            }

            $total += $poids;
        }

        return $total === self::TOTAL_ATTENDU;
    }

    /**
     * @param  array<string, string|int|float>  $poidsParComposante
     * @return array<string, int> code => poids en centièmes
     *
     * @throws ValidationException
     */
    private function valider(array $poidsParComposante, StatutEvaluation $statut): array
    {
        if ($poidsParComposante === []) {
            throw ValidationException::withMessages(['poids' => ['Au moins une composante d\'évaluation est requise.']]);
        }

        $codesConnus = ComposanteEvaluation::query()
            ->where('actif', true)
            ->whereIn('code', array_map('strval', array_keys($poidsParComposante)))
            ->pluck('code')
            ->all();

        $centiemes = [];
        $total = 0;

        foreach ($poidsParComposante as $code => $poids) {
            $code = (string) $code;

            if (! in_array($code, $codesConnus, true)) {
                throw ValidationException::withMessages(['composante' => ["La composante d'évaluation « {$code} » n'existe pas ou est inactive."]]);
            }

            $valeur = Centiemes::depuis($poids);

            if ($valeur === null || $valeur <= 0 || $valeur > self::TOTAL_ATTENDU) {
                throw ValidationException::withMessages(['poids' => ["Le poids de « {$code} » doit être strictement positif, au plus 100, avec deux décimales au maximum."]]);
            }

            $centiemes[$code] = $valeur;
            $total += $valeur;
        }

        if ($total > self::TOTAL_ATTENDU) {
            throw ValidationException::withMessages(['poids' => ['Le total des pondérations ne peut pas dépasser 100.']]);
        }

        if ($statut === StatutEvaluation::Verifie && $total !== self::TOTAL_ATTENDU) {
            throw ValidationException::withMessages(['poids' => ['Une configuration vérifiée doit totaliser exactement 100.']]);
        }

        return $centiemes;
    }
}
