<?php

namespace App\Services;

use App\Enums\AnomalieAcademique;
use App\Enums\StatutCorrection;
use App\Enums\StatutEvaluation;
use App\Models\CorrectionDonnees;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Support\AnomalieDetectee;
use Illuminate\Database\Eloquent\Builder;

/**
 * Détection des anomalies académiques (D12), déterministe et sans écriture : rien n'est persisté, la liste
 * est recalculée à chaque lecture à partir de deux sources seulement :
 *  1. les codes relevés à l'import dans les fiches officielles (colonne « anomalies », jamais modifiée) ;
 *  2. des constats objectifs sur les valeurs stockées, sans règle académique inventée :
 *     coefficient vide (UE / ECUE), code ECUE §3.1 différent du code d'annexe conservé, même code ECUE porté
 *     par plusieurs ECUE du programme.
 * Un même code sur un même élément n'apparaît qu'une fois (origine fusionnée).
 */
class DetectionAnomaliesService
{
    /**
     * @return list<AnomalieDetectee>
     */
    public function pourProgramme(Programme $programme): array
    {
        return $this->pour(Programme::query()->whereKey($programme->getKey()));
    }

    /**
     * Anomalies de tous les programmes visibles par le compte (coordinateur : programmes confiés).
     *
     * @return list<AnomalieDetectee>
     */
    public function pourLecteur(User $lecteur): array
    {
        return $this->pour(Programme::query()->visiblesPar($lecteur));
    }

    /**
     * @param  Builder<Programme>  $requete
     * @return list<AnomalieDetectee>
     */
    private function pour(Builder $requete): array
    {
        $programmes = $requete
            ->with(['specialite', 'anneeUniversitaire', 'unites' => fn ($q) => $q->orderBy('semestre')->orderBy('code'), 'unites.matieres.matiere'])
            ->orderBy('niveau')->orderBy('id')
            ->get();
        [$appliquees, $ouvertes] = $this->corrections($programmes->modelKeys());

        $anomalies = [];

        foreach ($programmes as $programme) {
            array_push($anomalies, ...$this->detecter($programme, $appliquees, $ouvertes));
        }

        return $anomalies;
    }

    /**
     * Anomalies d'un seul élément (recalcul du statut des données après une correction appliquée).
     *
     * @return list<AnomalieDetectee>
     */
    public function pourCible(UniteEnseignement|ProgrammeMatiere $cible): array
    {
        $programmeId = $cible instanceof UniteEnseignement ? $cible->programme_id : $cible->unite->programme_id;
        $type = $cible instanceof UniteEnseignement ? 'unite' : 'ecue';

        return array_values(array_filter(
            $this->pour(Programme::query()->whereKey($programmeId)),
            fn (AnomalieDetectee $a): bool => $a->cibleType === $type && $a->cible->getKey() === $cible->getKey(),
        ));
    }

    /**
     * Un élément « à confirmer » devient « vérifié » quand toutes ses anomalies d'import qui mettent en doute
     * une valeur académique sont résolues (une décision institutionnelle en attente le bloque).
     */
    public function toutesResolues(UniteEnseignement|ProgrammeMatiere $cible): bool
    {
        foreach ($this->pourCible($cible) as $anomalie) {
            if ($anomalie->origine !== 'detection' && $anomalie->code->affecteLesValeursAcademiques() && $anomalie->etat !== 'resolue') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, true>  $appliquees  « type:id:champ » ayant une correction appliquée
     * @param  array<string, int>  $ouvertes  « type:id:champ » => id de la correction ouverte
     * @return list<AnomalieDetectee>
     */
    private function detecter(Programme $programme, array $appliquees, array $ouvertes): array
    {
        $codesEcue = [];

        foreach ($programme->unites as $unite) {
            foreach ($unite->matieres as $ecue) {
                $unite->setRelation('programme', $programme);
                $ecue->setRelation('unite', $unite);

                if ($ecue->code_ecue !== null && trim($ecue->code_ecue) !== '') {
                    $codesEcue[mb_strtoupper(trim($ecue->code_ecue))][] = $ecue->id;
                }
            }
        }

        $anomalies = [];

        foreach ($programme->unites as $unite) {
            $constats = [];

            if ($unite->coefficient === null) {
                $constats[AnomalieAcademique::CoefficientUeAbsent->value] = 'Coefficient de l\'UE vide en base.';
            }

            array_push($anomalies, ...$this->fusionner($programme, 'unite', $unite, $constats, $appliquees, $ouvertes));

            foreach ($unite->matieres as $ecue) {
                $constats = [];

                if ($ecue->coefficient === null) {
                    $constats[AnomalieAcademique::CoefficientEcueAbsent->value] = 'Coefficient de l\'ECUE vide en base.';
                }

                if ($ecue->code_ecue !== null && $ecue->code_ecue_annexe !== null
                    && mb_strtoupper(trim($ecue->code_ecue)) !== mb_strtoupper(trim($ecue->code_ecue_annexe))) {
                    $constats[AnomalieAcademique::CodeAnnexeDifferent->value] = "Code §3.1 « {$ecue->code_ecue} », code d'annexe conservé « {$ecue->code_ecue_annexe} ».";
                }

                $memeCode = $ecue->code_ecue === null ? [] : ($codesEcue[mb_strtoupper(trim($ecue->code_ecue))] ?? []);

                if (count($memeCode) > 1) {
                    $constats[AnomalieAcademique::CodeEcueDuplique->value] = "Le code « {$ecue->code_ecue} » est porté par ".count($memeCode).' ECUE de ce programme.';
                }

                array_push($anomalies, ...$this->fusionner($programme, 'ecue', $ecue, $constats, $appliquees, $ouvertes));
            }
        }

        return $anomalies;
    }

    /**
     * @param  array<string, string>  $constats  code => preuve du constat en base
     * @param  array<string, true>  $appliquees
     * @param  array<string, int>  $ouvertes
     * @return list<AnomalieDetectee>
     */
    private function fusionner(Programme $programme, string $type, UniteEnseignement|ProgrammeMatiere $cible, array $constats, array $appliquees, array $ouvertes): array
    {
        $importees = $cible->anomalies ?? [];
        $provenance = trim(($cible->source_document ?? '').($cible->source_section ? ' — '.$cible->source_section : ''));
        $resultat = [];

        foreach (array_unique([...$importees, ...array_keys($constats)]) as $valeur) {
            $code = AnomalieAcademique::tryFrom($valeur);

            if ($code === null) {
                continue;
            }

            $importee = in_array($valeur, $importees, true);
            $preuves = [];

            if ($importee) {
                $preuves[] = 'Relevée à l\'import'.($provenance !== '' ? " ({$provenance})" : '').'.';
            }

            if (isset($constats[$valeur])) {
                $preuves[] = $constats[$valeur];
            }

            $prefixe = "{$type}:{$cible->getKey()}:";
            $enCours = [];

            foreach ($code->champs() as $champ) {
                if (isset($ouvertes[$prefixe.$champ])) {
                    $enCours[$champ] = $ouvertes[$prefixe.$champ];
                }
            }

            $resultat[] = new AnomalieDetectee(
                code: $code,
                programme: $programme,
                cibleType: $type,
                cible: $cible,
                origine: match (true) {
                    $importee && isset($constats[$valeur]) => 'import_et_detection',
                    $importee => 'import',
                    default => 'detection',
                },
                preuves: $preuves,
                etat: $this->etat($code, $cible, $prefixe, $appliquees, $enCours),
                correctionsOuvertes: $enCours,
            );
        }

        return $resultat;
    }

    /**
     * @param  array<string, true>  $appliquees
     * @param  array<string, int>  $enCours
     */
    private function etat(AnomalieAcademique $code, UniteEnseignement|ProgrammeMatiere $cible, string $prefixe, array $appliquees, array $enCours): string
    {
        if ($code->nature() === 'signalement') {
            return 'information';
        }

        if ($code->nature() === 'decision') {
            // Pondérations : résolues seulement par des règles d'évaluation vérifiées (D15) ; règle de choix
            // d'une UE optionnelle : décision D07, jamais résolue ici.
            $verifiees = match (true) {
                $code === AnomalieAcademique::UniteOptionnelleRegleChoixAbsente => false,
                $cible instanceof ProgrammeMatiere => $cible->evaluation_statut === StatutEvaluation::Verifie,
                default => $cible->matieres->isNotEmpty() && $cible->matieres->every(fn (ProgrammeMatiere $e): bool => $e->evaluation_statut === StatutEvaluation::Verifie),
            };

            return $verifiees ? 'resolue' : 'decision';
        }

        $champs = $code->champs();

        if (array_filter($champs, fn (string $champ): bool => ! isset($appliquees[$prefixe.$champ])) === []) {
            return 'resolue';
        }

        return $enCours === [] ? 'ouverte' : 'en_cours';
    }

    /**
     * @param  array<int, int|string>  $programmeIds  clés des programmes (modelKeys())
     * @return array{0: array<string, true>, 1: array<string, int>}
     */
    private function corrections(array $programmeIds): array
    {
        $appliquees = [];
        $ouvertes = [];

        CorrectionDonnees::query()
            ->whereIn('programme_id', $programmeIds)
            ->whereIn('statut', [StatutCorrection::Appliquee->value, ...StatutCorrection::OUVERTS])
            ->get(['id', 'cible_type', 'unite_enseignement_id', 'programme_matiere_id', 'champ', 'statut'])
            ->each(function (CorrectionDonnees $correction) use (&$appliquees, &$ouvertes): void {
                $id = $correction->unite_enseignement_id ?? $correction->programme_matiere_id;

                if ($id === null) {
                    return;
                }

                $cle = "{$correction->cible_type}:{$id}:{$correction->champ}";

                if ($correction->statut === StatutCorrection::Appliquee) {
                    $appliquees[$cle] = true;
                } else {
                    $ouvertes[$cle] = $correction->id;
                }
            });

        return [$appliquees, $ouvertes];
    }
}
