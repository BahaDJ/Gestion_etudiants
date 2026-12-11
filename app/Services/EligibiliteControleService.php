<?php

namespace App\Services;

use App\Models\Etudiant;
use App\Models\ProgrammeMatiere;
use App\Models\ResultatAcademique;
use App\Models\SessionControle;
use App\Support\Fraction;
use App\Support\NoeudResultat;
use App\Support\ParametresAcademiques;

/**
 * Éligibilité à la session de contrôle (D-RESIT-01), évaluée sur les seuls résultats OFFICIELS figés de la session
 * principale et selon la version de règles de la session. Jamais supposée : toute donnée ou règle manquante donne
 * « indetermine » avec son explication. Une UE validée (ou capitalisée) n'ouvre jamais droit au contrôle.
 */
class EligibiliteControleService
{
    public const ELIGIBLE = 'eligible';

    public const NON_ELIGIBLE = 'non_eligible';

    public const INDETERMINE = 'indetermine';

    private const VALIDEES = [NoeudResultat::VALIDEE, NoeudResultat::VALIDEE_COMPENSATION];

    /**
     * @return array{statut: string, raison: string, matieres: list<array{programme_matiere_id: int, code: string, libelle: string, statut: string, raison: string}>}
     */
    public function evaluer(SessionControle $session, Etudiant $etudiant): array
    {
        $session->loadMissing(['regleAcademique', 'programme.unites.matieres.regles.composante']);
        $p = ParametresAcademiques::depuis($session->regleAcademique->parametres);
        $global = fn (string $statut, string $raison): array => ['statut' => $statut, 'raison' => $raison, 'matieres' => []];

        if ($p->controleEligibilite === null || $p->controleComposante === null || $p->seuilValidation === null) {
            return $global(self::INDETERMINE, 'Règle d\'éligibilité au contrôle non décidée dans la version de règles (D-RESIT-01).');
        }

        if ($etudiant->classe->programme_id !== $session->programme_id) {
            return $global(self::NON_ELIGIBLE, 'L\'étudiant ne suit pas ce programme.');
        }

        $semestre = $this->officielPrincipal($etudiant, $session, "S{$session->semestre}");

        if ($semestre === null) {
            return $global(self::INDETERMINE, "Résultat de la session principale du semestre {$session->semestre} non figé.");
        }

        if (in_array($semestre->decision, self::VALIDEES, true)) {
            return $global(self::NON_ELIGIBLE, 'Semestre validé à la session principale.');
        }

        if ($semestre->decision === NoeudResultat::NON_DETERMINEE) {
            $annee = $this->officielPrincipal($etudiant, $session, 'ANNEE');

            if ($annee !== null && in_array($annee->decision, self::VALIDEES, true)) {
                return $global(self::NON_ELIGIBLE, 'Année validée à la session principale.');
            }

            if ($annee === null || $annee->decision !== NoeudResultat::NON_VALIDEE) {
                return $global(self::INDETERMINE, 'Décision du semestre reportée à l\'année, et résultat annuel non figé ou non déterminé.');
            }
        }

        $matieres = [];
        $pms = $session->programme->unites->flatMap->matieres->keyBy('id');

        foreach ($semestre->detail['arbre']['enfants'] ?? [] as $ue) {
            if (in_array($ue['decision'], self::VALIDEES, true)) {
                continue;
            }

            foreach ($ue['enfants'] as $ecue) {
                $pm = $pms->get($ecue['ref'] ?? 0);

                if ($pm instanceof ProgrammeMatiere) {
                    $matieres[] = $this->evaluerEcue($pm, $ue, $ecue, $p);
                }
            }
        }

        $statuts = array_column($matieres, 'statut');

        return match (true) {
            in_array(self::ELIGIBLE, $statuts, true) => ['statut' => self::ELIGIBLE, 'raison' => 'Au moins un élément d\'UE non validée ouvre droit au contrôle.', 'matieres' => $matieres],
            in_array(self::INDETERMINE, $statuts, true) => ['statut' => self::INDETERMINE, 'raison' => 'Éligibilité indéterminée pour certains éléments.', 'matieres' => $matieres],
            default => ['statut' => self::NON_ELIGIBLE, 'raison' => 'Aucun élément n\'ouvre droit au contrôle.', 'matieres' => $matieres],
        };
    }

    /**
     * Éligibilité d'un seul ECUE (raccourci pour l'inscription).
     *
     * @return array{programme_matiere_id: int, code: string, libelle: string, statut: string, raison: string}|null
     */
    public function pourMatiere(SessionControle $session, Etudiant $etudiant, ProgrammeMatiere $pm): ?array
    {
        return collect($this->evaluer($session, $etudiant)['matieres'])->firstWhere('programme_matiere_id', $pm->id);
    }

    /**
     * @param  array<string, mixed>  $ue
     * @param  array<string, mixed>  $ecue
     * @return array{programme_matiere_id: int, code: string, libelle: string, statut: string, raison: string}
     */
    private function evaluerEcue(ProgrammeMatiere $pm, array $ue, array $ecue, ParametresAcademiques $p): array
    {
        $ligne = fn (string $statut, string $raison): array => ['programme_matiere_id' => $pm->id, 'code' => (string) $ecue['code'], 'libelle' => (string) $ecue['libelle'], 'statut' => $statut, 'raison' => $raison];

        if ($ue['decision'] === NoeudResultat::NON_DETERMINEE && $ue['statut'] === NoeudResultat::CALCULE) {
            return $ligne(self::INDETERMINE, "Décision de l'UE {$ue['code']} non déterminée.");
        }

        if (! $pm->regles->contains(fn ($r) => $r->composante->code === $p->controleComposante)) {
            return $ligne(self::NON_ELIGIBLE, "Aucune composante {$p->controleComposante} pondérée : pas d'épreuve de contrôle pour cet élément.");
        }

        if ($p->controleEligibilite === 'ecue_des_ue_non_validees') {
            return $ligne(self::ELIGIBLE, "Élément de l'UE non validée {$ue['code']}.");
        }

        if ($ecue['moyenne'] === null) {
            return $ligne(self::INDETERMINE, 'Moyenne de l\'élément non calculée (évaluation incomplète) : décision administrative requise.');
        }

        $publiee = Fraction::depuisPubliee((string) $ecue['moyenne']);

        return $publiee->comparer($p->seuilValidation ?? Fraction::zero()) < 0
            ? $ligne(self::ELIGIBLE, "Moyenne {$ecue['moyenne']} sous le seuil, dans l'UE non validée {$ue['code']}.")
            : $ligne(self::NON_ELIGIBLE, "Moyenne {$ecue['moyenne']} au moins égale au seuil.");
    }

    private function officielPrincipal(Etudiant $etudiant, SessionControle $session, string $periode): ?ResultatAcademique
    {
        return ResultatAcademique::query()->where('etudiant_id', $etudiant->id)->where('programme_id', $session->programme_id)
            ->where('periode', $periode)->where('session', 'principale')->where('actif', true)->first();
    }
}
