<?php

namespace App\Services;

use App\Models\ProgrammeMatiere;
use App\Support\Centiemes;

/**
 * Moyenne d'un ECUE : somme pondérée des notes de ses composantes (poids en %, total 100).
 *
 * Périmètre volontairement restreint : ce service ne connaît ni les types de note (DS, EXAMEN, TP), dont
 * le rattachement aux composantes n'est pas décidé (D02), ni les moyennes d'UE, de semestre ou annuelle,
 * ni compensation, admission ou mention (D03, D04, D05). L'appelant fournit une note par composante.
 *
 * Comportement sans note : une note manquante rend la moyenne indisponible (jamais traitée comme 0),
 * en attendant la règle officielle (D04).
 */
class MoyenneEcueService
{
    /** 20,00 exprimé en centièmes. */
    private const NOTE_MAX = 2000;

    public function __construct(private readonly RegleEvaluationService $regles) {}

    /**
     * @param  array<string, string|int|float|null>  $notesParComposante  code de composante => note sur 20
     */
    public function calculer(ProgrammeMatiere $programmeMatiere, array $notesParComposante): ResultatMoyenneEcue
    {
        if (! $this->regles->estCalculable($programmeMatiere)) {
            return ResultatMoyenneEcue::indisponible(
                'La configuration d\'évaluation de cette matière n\'est pas vérifiée et complète (total 100) : aucune moyenne ne peut être calculée.'
            );
        }

        $somme = 0;

        foreach ($programmeMatiere->regles()->with('composante')->get() as $regle) {
            $code = $regle->composante->code;
            $brute = $notesParComposante[$code] ?? null;

            if ($brute === null || (is_string($brute) && trim($brute) === '')) {
                return ResultatMoyenneEcue::indisponible("Note manquante pour la composante « {$code} » : la moyenne n'est pas calculée.");
            }

            $note = Centiemes::depuis($brute);

            if ($note === null || $note > self::NOTE_MAX) {
                return ResultatMoyenneEcue::indisponible("La note de la composante « {$code} » doit être comprise entre 0 et 20 (deux décimales au plus).");
            }

            // poids (centièmes de %) × note (centièmes) = millionièmes de point : somme exacte en entiers.
            $somme += Centiemes::depuis((string) $regle->poids) * $note;
        }

        return ResultatMoyenneEcue::disponible(Centiemes::formater($somme, 6));
    }
}
