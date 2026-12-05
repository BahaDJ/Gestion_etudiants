<?php

namespace App\Services;

use App\Enums\AnomalieAcademique;
use App\Enums\StatutCorrection;
use App\Enums\StatutDonnees;
use App\Exceptions\ConflitAcademiqueException;
use App\Http\Requests\ProposerCorrectionRequest;
use App\Models\CorrectionDonnees;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Support\ChampsCorrigeables;
use App\Support\ReglesFormulaire;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Workflow des corrections de données sources (D12) : proposer → soumettre → approuver / rejeter → appliquer,
 * ou annuler ; conflit si la valeur visée a changé. Seul point d'écriture de corrections_donnees.
 *
 * Garanties :
 * - chaque transition verrouille la correction (FOR UPDATE), revérifie son statut et suit la carte
 *   StatutCorrection::transitionsPossibles() ; deux décisions concurrentes ne peuvent pas aboutir toutes les deux ;
 * - la valeur visée est revérifiée (sous verrou) à la soumission, à l'approbation et à l'application : si elle a
 *   changé ou si l'élément a été supprimé, la correction passe en « conflit » et n'est jamais appliquée ni rebasée ;
 * - l'application passe par EditionProgrammeService (verrou du programme, brouillon ou à corriger seulement,
 *   règles de validation de l'éditeur, journal) : aucune écriture directe sur un programme actif, une classe,
 *   une inscription ou une note ;
 * - la valeur d'origine de l'import (« valeurs_importees ») et les anomalies relevées ne sont jamais modifiées ;
 * - chaque action est inscrite au journal d'audit, dans la même transaction.
 */
class CorrectionDonneesService
{
    public function __construct(
        private readonly ProgrammeService $programmes,
        private readonly EditionProgrammeService $edition,
        private readonly DetectionAnomaliesService $detection,
        private readonly JournalAuditService $journal,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees  cible_type, cible_id, champ, valeur_proposee, motif, reference_source, anomalie
     *
     * @throws ValidationException
     */
    public function proposer(Programme $programme, array $donnees): CorrectionDonnees
    {
        if (is_scalar($donnees['valeur_proposee'] ?? null)) {
            $donnees['valeur_proposee'] = (string) $donnees['valeur_proposee'];
        }

        $requete = new ProposerCorrectionRequest;
        /** @var array{cible_type: string, cible_id: int|string, champ: string, valeur_proposee?: string|null, motif: string, reference_source?: string|null, anomalie?: string|null} $valides */
        $valides = Validator::make($donnees, $requete->rules(), ReglesFormulaire::messages($requete), ReglesFormulaire::attributs())->validate();

        $type = $valides['cible_type'];
        $champ = $valides['champ'];
        $anomalie = $valides['anomalie'] ?? null;

        if (! in_array($champ, ChampsCorrigeables::pour($type), true)) {
            throw ValidationException::withMessages(['champ' => ['Ce champ ne peut pas être corrigé sur '.($type === 'unite' ? 'une UE.' : 'un ECUE.')]]);
        }

        if ($anomalie !== null && ! in_array($champ, AnomalieAcademique::from($anomalie)->champs(), true)) {
            throw ValidationException::withMessages(['champ' => ['Ce champ n\'est pas concerné par l\'anomalie indiquée.']]);
        }

        if (trim($valides['motif']) === '') {
            throw ValidationException::withMessages(['motif' => ['Le motif de la correction est obligatoire.']]);
        }

        $valeur = ChampsCorrigeables::normaliser($champ, $valides['valeur_proposee'] ?? null);
        Validator::make(
            ['valeur_proposee' => $valeur],
            ['valeur_proposee' => $this->programmes->reglesChamp($type, $champ)],
            ReglesFormulaire::messages($requete) + ['gt' => 'Le champ :attribute doit être supérieur à :value.', 'between' => 'Le champ :attribute doit être compris entre :min et :max.', 'decimal' => 'Le champ :attribute accepte au plus deux décimales.'],
            ['valeur_proposee' => ChampsCorrigeables::libelle($champ)],
        )->validate();

        try {
            return DB::transaction(function () use ($programme, $type, $valides, $champ, $anomalie, $valeur): CorrectionDonnees {
                $verrouille = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();
                $this->exigerProgrammeCorrigeable($verrouille);
                $cible = $this->cible($type, (int) $valides['cible_id'], $verrouille->id, verrouiller: true)
                    ?? abort(404);

                $correction = new CorrectionDonnees;
                $correction->forceFill([
                    'programme_id' => $verrouille->id,
                    'cible_type' => $type,
                    'unite_enseignement_id' => $type === 'unite' ? $cible->getKey() : null,
                    'programme_matiere_id' => $type === 'ecue' ? $cible->getKey() : null,
                    'cible_libelle' => ChampsCorrigeables::libelleCible($cible),
                    'champ' => $champ,
                    'anomalie' => $anomalie,
                    'valeur_initiale' => ChampsCorrigeables::valeur($cible, $champ),
                    'valeur_proposee' => $valeur,
                    'motif' => trim($valides['motif']),
                    'reference_source' => filled($valides['reference_source'] ?? null) ? trim((string) $valides['reference_source']) : null,
                    'statut' => StatutCorrection::Proposee,
                    'propose_par' => Auth::id(),
                ])->save();

                $this->journal->enregistrer('correction.proposee', $correction, [
                    'champ' => $champ, 'valeur_initiale' => $correction->valeur_initiale, 'valeur_proposee' => $valeur,
                ]);

                return $correction;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages(['champ' => ['Une correction est déjà en cours pour ce champ de cet élément.']]);
            }

            throw $exception;
        }
    }

    /** @throws ValidationException */
    public function soumettre(CorrectionDonnees $correction): CorrectionDonnees
    {
        return $this->transition($correction, StatutCorrection::EnRevue, function (CorrectionDonnees $verrouillee): CorrectionDonnees {
            $verrouillee->forceFill(['statut' => StatutCorrection::EnRevue])->save();
            $this->journal->enregistrer('correction.soumise', $verrouillee);

            return $verrouillee;
        }, verifierValeur: true);
    }

    /** @throws ValidationException */
    public function approuver(CorrectionDonnees $correction, ?string $motif = null): CorrectionDonnees
    {
        return $this->transition($correction, StatutCorrection::Approuvee, function (CorrectionDonnees $verrouillee) use ($motif): CorrectionDonnees {
            $this->exigerReviseurDistinct($verrouillee);
            $verrouillee->forceFill([
                'statut' => StatutCorrection::Approuvee,
                'revise_par' => Auth::id(),
                'decide_le' => now(),
                'motif_decision' => filled($motif) ? trim((string) $motif) : null,
            ])->save();
            $this->journal->enregistrer('correction.approuvee', $verrouillee, ['motif' => $verrouillee->motif_decision]);

            return $verrouillee;
        }, verifierValeur: true);
    }

    /** @throws ValidationException */
    public function rejeter(CorrectionDonnees $correction, string $motif): CorrectionDonnees
    {
        if (trim($motif) === '') {
            throw ValidationException::withMessages(['motif_decision' => ['Le motif du rejet est obligatoire.']]);
        }

        return $this->transition($correction, StatutCorrection::Rejetee, function (CorrectionDonnees $verrouillee) use ($motif): CorrectionDonnees {
            $this->exigerReviseurDistinct($verrouillee);
            $verrouillee->forceFill([
                'statut' => StatutCorrection::Rejetee,
                'revise_par' => Auth::id(),
                'decide_le' => now(),
                'motif_decision' => trim($motif),
            ])->save();
            $this->journal->enregistrer('correction.rejetee', $verrouillee, ['motif' => $verrouillee->motif_decision]);

            return $verrouillee;
        });
    }

    /** @throws ValidationException */
    public function annuler(CorrectionDonnees $correction, ?string $motif = null): CorrectionDonnees
    {
        return $this->transition($correction, StatutCorrection::Annulee, function (CorrectionDonnees $verrouillee) use ($motif): CorrectionDonnees {
            $verrouillee->forceFill([
                'statut' => StatutCorrection::Annulee,
                'motif_decision' => filled($motif) ? trim((string) $motif) : $verrouillee->motif_decision,
            ])->save();
            $this->journal->enregistrer('correction.annulee', $verrouillee, ['motif' => filled($motif) ? trim((string) $motif) : null]);

            return $verrouillee;
        });
    }

    /**
     * Applique une correction approuvée. Retourne la correction « appliquée », ou « conflit » si la valeur visée a
     * changé (ou l'élément a disparu) depuis la proposition. Une erreur de validation ou un programme non
     * modifiable annule tout : la correction reste « approuvée » et rien n'est écrit.
     *
     * @throws ValidationException
     */
    public function appliquer(CorrectionDonnees $correction): CorrectionDonnees
    {
        return DB::transaction(function () use ($correction): CorrectionDonnees {
            $verrouillee = CorrectionDonnees::query()->whereKey($correction->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouillee->statut !== StatutCorrection::Approuvee) {
                throw ValidationException::withMessages(['statut' => [$verrouillee->statut === StatutCorrection::Appliquee
                    ? 'Cette correction a déjà été appliquée.'
                    : "Seule une correction approuvée peut être appliquée (statut actuel : « {$verrouillee->statut->libelle()} »)."]]);
            }

            $programme = Programme::query()->whereKey($verrouillee->programme_id)->lockForUpdate()->firstOrFail();
            $this->exigerProgrammeCorrigeable($programme);

            $cible = $this->cibleDe($verrouillee, verrouiller: true);
            $conflit = $this->conflit($verrouillee, $cible);

            if ($conflit !== null || $cible === null) {
                return $this->marquerConflit($verrouillee, (string) $conflit);
            }

            $avant = ChampsCorrigeables::valeur($cible, $verrouillee->champ);

            if ($verrouillee->valeur_proposee !== $avant) {
                $this->ecrire($cible, [$verrouillee->champ => $verrouillee->valeur_proposee]);
                $cible->refresh();
            }

            $verrouillee->forceFill([
                'statut' => StatutCorrection::Appliquee,
                'applique_par' => Auth::id(),
                'applique_le' => now(),
            ])->save();

            $verifie = false;

            if ($cible->statut_donnees === StatutDonnees::AConfirmer && $this->detection->toutesResolues($cible)) {
                $cible->forceFill(['statut_donnees' => StatutDonnees::Verifie])->save();
                $verifie = true;
            }

            $details = [
                'correction_id' => $verrouillee->id, 'cible' => $verrouillee->cible_libelle, 'champ' => $verrouillee->champ,
                'avant' => $avant, 'apres' => $verrouillee->valeur_proposee, 'statut_donnees_verifie' => $verifie,
            ];
            $this->journal->enregistrer('correction.appliquee', $verrouillee, $details);
            $this->journal->enregistrer('programme.correction_appliquee', $programme, $details);

            return $verrouillee;
        });
    }

    /** Valeur actuelle du champ visé (null aussi si l'élément a été supprimé : voir cibleDe()). */
    public function valeurActuelle(CorrectionDonnees $correction): ?string
    {
        $cible = $this->cibleDe($correction);

        return $cible === null ? null : ChampsCorrigeables::valeur($cible, $correction->champ);
    }

    public function cibleDe(CorrectionDonnees $correction, bool $verrouiller = false): UniteEnseignement|ProgrammeMatiere|null
    {
        $id = $correction->cible_type === 'unite' ? $correction->unite_enseignement_id : $correction->programme_matiere_id;

        return $id === null ? null : $this->cible($correction->cible_type, $id, $correction->programme_id, $verrouiller);
    }

    /**
     * @param  Closure(CorrectionDonnees): CorrectionDonnees  $operation
     *
     * @throws ValidationException
     */
    private function transition(CorrectionDonnees $correction, StatutCorrection $vers, Closure $operation, bool $verifierValeur = false): CorrectionDonnees
    {
        return DB::transaction(function () use ($correction, $vers, $operation, $verifierValeur): CorrectionDonnees {
            $verrouillee = CorrectionDonnees::query()->whereKey($correction->getKey())->lockForUpdate()->firstOrFail();

            if (! $verrouillee->statut->peutPasserA($vers)) {
                throw ValidationException::withMessages(['statut' => ["Une correction « {$verrouillee->statut->libelle()} » ne peut pas passer à « {$vers->libelle()} »."]]);
            }

            $conflit = $verifierValeur ? $this->conflit($verrouillee, $this->cibleDe($verrouillee, verrouiller: true)) : null;

            if ($conflit !== null) {
                return $this->marquerConflit($verrouillee, $conflit);
            }

            return $operation($verrouillee);
        });
    }

    private function conflit(CorrectionDonnees $correction, UniteEnseignement|ProgrammeMatiere|null $cible): ?string
    {
        if ($cible === null) {
            return 'L\'élément visé a été supprimé.';
        }

        $actuelle = ChampsCorrigeables::valeur($cible, $correction->champ);

        if ($actuelle === $correction->valeur_initiale) {
            return null;
        }

        return 'La valeur actuelle ('.($actuelle ?? 'vide').') diffère de la valeur constatée à la proposition ('
            .($correction->valeur_initiale ?? 'vide').'). Une nouvelle proposition, revue sur la valeur actuelle, est nécessaire.';
    }

    private function marquerConflit(CorrectionDonnees $correction, string $motif): CorrectionDonnees
    {
        $correction->forceFill(['statut' => StatutCorrection::Conflit, 'motif_conflit' => $motif])->save();
        $this->journal->enregistrer('correction.conflit', $correction, ['motif' => $motif]);

        return $correction;
    }

    /**
     * @param  array<string, string|null>  $donnees
     *
     * @throws ValidationException
     */
    private function ecrire(UniteEnseignement|ProgrammeMatiere $cible, array $donnees): void
    {
        try {
            $cible instanceof UniteEnseignement
                ? $this->edition->modifierUnite($cible, $donnees)
                : $this->edition->modifierMatiere($cible, $donnees);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['application' => array_merge(...array_values($exception->errors()))]);
        } catch (ConflitAcademiqueException $exception) {
            throw ValidationException::withMessages(['application' => [$exception->getMessage()]]);
        }
    }

    /** @throws ValidationException */
    private function exigerProgrammeCorrigeable(Programme $programme): void
    {
        if (! $programme->statut->editableEnBrouillon()) {
            throw ValidationException::withMessages(['statut' => ["Un programme « {$programme->statut->libelle()} » n'accepte pas de correction : seuls les brouillons et les programmes à corriger sont modifiables."]]);
        }
    }

    /** @throws ValidationException */
    private function exigerReviseurDistinct(CorrectionDonnees $correction): void
    {
        if (config('scolarite.corrections.double_validation') && $correction->propose_par !== null && $correction->propose_par === Auth::id()) {
            throw ValidationException::withMessages(['statut' => ['La double validation est exigée : l\'auteur de la proposition ne peut pas la décider.']]);
        }
    }

    /**
     * Élément visé, toujours limité au programme donné (un identifiant forgé d'un autre programme n'est pas trouvé).
     */
    private function cible(string $type, int $id, int $programmeId, bool $verrouiller = false): UniteEnseignement|ProgrammeMatiere|null
    {
        $requete = $type === 'unite'
            ? UniteEnseignement::query()->whereKey($id)->where('programme_id', $programmeId)
            : ProgrammeMatiere::query()->whereKey($id)->whereHas('unite', fn ($q) => $q->where('programme_id', $programmeId));

        return $verrouiller ? $requete->lockForUpdate()->first() : $requete->first();
    }
}
