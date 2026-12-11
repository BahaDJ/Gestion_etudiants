<?php

namespace App\Services;

use App\Enums\StatutChoixOption;
use App\Enums\StatutSessionControle;
use App\Models\ChoixOption;
use App\Models\DecisionProgression;
use App\Models\Etudiant;
use App\Models\GroupeOption;
use App\Models\InscriptionControle;
use App\Models\Programme;
use App\Models\UniteEnseignement;
use App\Support\NoeudResultat;
use App\Support\ParametresAcademiques;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crédits (D-CRED-01) et progression (D-PROG-01), à partir des seuls résultats officiels figés (contrôle prioritaire
 * sur la session principale) et de la version de règles en vigueur. Les crédits sont ceux des UE (jamais déduits
 * des coefficients). Une évaluation n'inscrit personne : la décision est confirmée par l'administration (motif
 * obligatoire si elle s'écarte de l'évaluation), puis l'inscription suivante reste une opération de scolarité.
 */
class ProgressionService
{
    public const ADMIS = 'admis';

    public const REDOUBLEMENT = 'redoublement';

    public const CONTROLE_EN_ATTENTE = 'controle_en_attente';

    public const DECISION_EN_ATTENTE = 'decision_en_attente';

    public const INDETERMINE = 'indetermine';

    public function __construct(
        private readonly ResultatsAcademiquesService $resultats,
        private readonly RegleAcademiqueService $regles,
        private readonly JournalAuditService $journal,
    ) {}

    /**
     * Bilan de crédits par UE. Statut d'une ligne : acquis, acquis_par_compensation, capitalise, non_acquis, indetermine.
     *
     * `a_recalculer` : périodes dont le résultat officiel est signalé « à recalculer » (crédits potentiellement périmés).
     *
     * @return array{lignes: list<array{semestre: int, code: string, intitule: string, credits: int|null, statut: string, optionnelle: bool, raison: string}>, totaux: array{tentes: int, acquis: int, capitalises: int, non_acquis: int, indetermines: int, optionnels: int}, semestres_manquants: list<int>, a_recalculer: list<string>}
     */
    public function credits(Etudiant $etudiant, Programme $programme, ?ParametresAcademiques $p = null): array
    {
        $p ??= ($version = $this->regles->enVigueur($programme)) ? ParametresAcademiques::depuis($version->parametres) : null;
        $unites = UniteEnseignement::query()->where('programme_id', $programme->id)->get()->keyBy('id');
        $lignes = [];
        $manquants = [];
        $aRecalculer = [];

        foreach ($programme->niveau->semestres() as $numero) {
            $resultat = $this->resultats->officiel($etudiant, $programme, "S{$numero}");

            if ($resultat === null) {
                $manquants[] = $numero;

                continue;
            }

            if ($resultat->a_recalculer) {
                $aRecalculer[] = "S{$numero}";
            }

            foreach ($resultat->detail['arbre']['enfants'] ?? [] as $ue) {
                $unite = $unites->get($ue['ref'] ?? 0);
                $credits = $unite?->credits;
                $capitalisee = array_any($ue['entrees'], fn (array $e): bool => isset($e['capitalisation']));

                [$statut, $raison] = match (true) {
                    $credits === null => ['indetermine', 'Crédits de l\'UE non définis.'],
                    $capitalisee => ['capitalise', 'UE capitalisée (décision approuvée).'],
                    $ue['decision'] === NoeudResultat::VALIDEE => ['acquis', 'UE validée.'],
                    $ue['decision'] === NoeudResultat::VALIDEE_COMPENSATION => match ($p?->creditsCompensation) {
                        'acquis' => ['acquis_par_compensation', 'UE validée par compensation : crédits acquis selon les règles.'],
                        'non_acquis' => ['non_acquis', 'UE validée par compensation : crédits non acquis selon les règles.'],
                        default => ['indetermine', 'Crédits d\'une UE compensée : règle non décidée (D-CRED-01).'],
                    },
                    $ue['decision'] === NoeudResultat::NON_VALIDEE => ['non_acquis', 'UE non validée.'],
                    default => ['indetermine', 'Décision de l\'UE non déterminée ('.$ue['statut'].').'],
                };

                $lignes[] = ['semestre' => $numero, 'code' => (string) $ue['code'], 'intitule' => (string) $ue['libelle'], 'credits' => $credits, 'statut' => $statut, 'optionnelle' => (bool) $unite?->optionnelle, 'raison' => $raison];
            }
        }

        $somme = fn (array $statuts): int => (int) array_sum(array_map(fn (array $l) => in_array($l['statut'], $statuts, true) ? (int) $l['credits'] : 0, $lignes));

        return [
            'lignes' => $lignes,
            'totaux' => [
                'tentes' => (int) array_sum(array_map(fn (array $l) => (int) $l['credits'], $lignes)),
                'acquis' => $somme(['acquis', 'acquis_par_compensation']),
                'capitalises' => $somme(['capitalise']),
                'non_acquis' => $somme(['non_acquis']),
                'indetermines' => count(array_filter($lignes, fn (array $l) => $l['statut'] === 'indetermine')),
                'optionnels' => (int) array_sum(array_map(fn (array $l) => $l['optionnelle'] ? (int) $l['credits'] : 0, $lignes)),
            ],
            'semestres_manquants' => $manquants,
            'a_recalculer' => $aRecalculer,
        ];
    }

    /**
     * @return array{statut: string, raisons: list<string>, credits: array<string, mixed>, restantes: list<string>, obligations: list<string>, decision: DecisionProgression|null}
     */
    public function evaluer(Etudiant $etudiant, Programme $programme): array
    {
        $version = $this->regles->enVigueur($programme);
        $p = $version ? ParametresAcademiques::depuis($version->parametres) : null;
        $credits = $this->credits($etudiant, $programme, $p);
        $restantes = array_values(array_map(fn (array $l) => $l['code'], array_filter($credits['lignes'], fn (array $l) => $l['statut'] === 'non_acquis')));
        $obligations = $this->obligations($etudiant, $programme);
        $decision = DecisionProgression::query()->where('etudiant_id', $etudiant->id)->where('programme_id', $programme->id)->where('actif', true)->first();
        $resultat = fn (string $statut, string ...$raisons): array => ['statut' => $statut, 'raisons' => array_values($raisons), 'credits' => $credits, 'restantes' => $restantes, 'obligations' => $obligations, 'decision' => $decision];

        if ($p === null || $p->progression === null || ($p->progression === 'credits_minimum' && $p->progressionCreditsMin === null)) {
            return $resultat(self::INDETERMINE, 'Règle de passage non décidée (D-PROG-01) ou aucune version de règles en vigueur.');
        }

        if (InscriptionControle::query()->where('etudiant_id', $etudiant->id)->where('statut', InscriptionControle::INSCRITE)
            ->whereHas('session', fn ($q) => $q->where('programme_id', $programme->id)->where('statut', '!=', StatutSessionControle::Cloturee->value))->exists()) {
            return $resultat(self::CONTROLE_EN_ATTENTE, 'Inscrit(e) à une session de contrôle non clôturée.');
        }

        if ($obligations !== []) {
            return $resultat(self::DECISION_EN_ATTENTE, ...$obligations);
        }

        $annee = $this->resultats->officiel($etudiant, $programme, 'ANNEE');

        if ($annee === null) {
            return $resultat(self::INDETERMINE, 'Résultat annuel officiel non figé.');
        }

        // Jamais d'évaluation sur un résultat officiel périmé (correction, capitalisation, choix d'option…).
        $perimes = [...$credits['a_recalculer'], ...($annee->a_recalculer ? ['ANNEE'] : [])];

        if ($perimes !== []) {
            return $resultat(self::INDETERMINE, 'Résultats officiels à recalculer avant toute évaluation : '.implode(', ', $perimes).'.');
        }

        $source = $annee->session === 'controle' ? 'après la session de contrôle' : 'à la session principale';

        if ($p->progression === 'annee_validee') {
            return match ($annee->decision) {
                NoeudResultat::VALIDEE, NoeudResultat::VALIDEE_COMPENSATION => $resultat(self::ADMIS, "Année validée {$source}."),
                NoeudResultat::NON_VALIDEE => $resultat(self::REDOUBLEMENT, "Année non validée {$source}."),
                default => $resultat(self::INDETERMINE, 'Décision annuelle non déterminée.'),
            };
        }

        if ($credits['totaux']['indetermines'] > 0 || $credits['semestres_manquants'] !== []) {
            return $resultat(self::INDETERMINE, 'Crédits indéterminés ou semestres sans résultat figé.');
        }

        $obtenus = $credits['totaux']['acquis'] + $credits['totaux']['capitalises'];

        return $obtenus >= (int) $p->progressionCreditsMin
            ? $resultat(self::ADMIS, "{$obtenus} crédits obtenus ≥ {$p->progressionCreditsMin} requis.")
            : $resultat(self::REDOUBLEMENT, "{$obtenus} crédits obtenus < {$p->progressionCreditsMin} requis.");
    }

    /**
     * Confirmation administrative de la décision. Motif obligatoire si la décision diffère de l'évaluation ou si
     * l'évaluation n'est pas conclusive. N'inscrit pas l'étudiant.
     *
     * @throws ValidationException
     */
    public function confirmer(Etudiant $etudiant, Programme $programme, string $decision, ?string $motif = null): DecisionProgression
    {
        $motif = trim((string) $motif);

        if (! in_array($decision, [self::ADMIS, self::REDOUBLEMENT], true)) {
            throw ValidationException::withMessages(['decision' => ['Décision invalide.']]);
        }

        return DB::transaction(function () use ($etudiant, $programme, $decision, $motif): DecisionProgression {
            Etudiant::query()->whereKey($etudiant->id)->lockForUpdate()->first();
            $evaluation = $this->evaluer($etudiant, $programme);

            if ($evaluation['statut'] !== $decision && $motif === '') {
                throw ValidationException::withMessages(['motif' => ["L'évaluation est « {$evaluation['statut']} » : une décision « {$decision} » exige un motif (dérogation)."]]);
            }

            $precedente = $evaluation['decision'];
            $precedente?->forceFill(['actif' => false])->save();

            $nouvelle = new DecisionProgression;
            $nouvelle->forceFill([
                'etudiant_id' => $etudiant->id, 'programme_id' => $programme->id, 'statut_evalue' => $evaluation['statut'], 'decision' => $decision,
                'motif' => $motif === '' ? null : $motif, 'actif' => true, 'confirmee_par' => Auth::user()?->id,
                'evaluation' => ['raisons' => $evaluation['raisons'], 'totaux' => $evaluation['credits']['totaux'], 'restantes' => $evaluation['restantes'], 'obligations' => $evaluation['obligations']],
            ])->save();
            $this->journal->enregistrer('progression.confirmee', $nouvelle, [
                'etudiant_id' => $etudiant->id, 'statut_evalue' => $evaluation['statut'], 'decision' => $decision, 'motif' => $motif,
                'avant' => $precedente?->decision, 'derogation' => $evaluation['statut'] !== $decision,
            ]);

            return $nouvelle;
        });
    }

    /**
     * Obligations bloquantes : choix d'UE optionnelles non complets (D-OPT).
     *
     * @return list<string>
     */
    public function obligations(Etudiant $etudiant, Programme $programme): array
    {
        $obligations = [];

        foreach (GroupeOption::query()->where('programme_id', $programme->id)->orderBy('semestre')->get() as $groupe) {
            $valides = ChoixOption::query()->where('groupe_option_id', $groupe->id)->where('etudiant_id', $etudiant->id)->where('statut', StatutChoixOption::Valide->value)->count();

            if ($valides < $groupe->nombre_choix) {
                $obligations[] = "Choix d'options « {$groupe->libelle} » (S{$groupe->semestre}) : {$valides} validé(s) sur {$groupe->nombre_choix}.";
            }
        }

        return $obligations;
    }
}
