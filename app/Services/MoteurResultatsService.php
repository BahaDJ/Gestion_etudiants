<?php

namespace App\Services;

use App\Enums\StatutCapitalisation;
use App\Enums\StatutChoixOption;
use App\Enums\StatutFeuille;
use App\Enums\StatutSaisie;
use App\Models\ChoixOption;
use App\Models\Etudiant;
use App\Models\GroupeOption;
use App\Models\InscriptionControle;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\RegleAcademique;
use App\Models\SaisieNote;
use App\Models\UeCapitalisee;
use App\Models\UniteEnseignement;
use App\Support\Fraction;
use App\Support\NoeudResultat;
use App\Support\ParametresAcademiques;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Moteur de calcul académique : ECUE → UE → semestre → année, à partir des seules saisies des feuilles PUBLIÉES
 * ou VERROUILLÉES (jamais un brouillon, une feuille soumise ou approuvée, ni le chemin historique D11).
 *
 * Toutes les règles viennent de la version de règles fournie (ParametresAcademiques) et de la configuration
 * d'évaluation vérifiée de chaque ECUE (RegleEvaluationService). Un paramètre non décidé rend le niveau
 * « non calculable » ou la décision « non déterminée » ; absent, dispensé et manquant ne valent jamais zéro.
 * Arithmétique exacte (Fraction) : l'arrondi n'intervient que sur la valeur publiée de chaque niveau.
 *
 * Session « controle » : les notes publiées des feuilles de la session de contrôle s'appliquent à la composante
 * désignée par les règles (controle_effet, controle_composante, controle_absence) ; la session principale n'est
 * jamais modifiée. Une UE capitalisée approuvée et reconnue remplace le calcul de l'UE ; une UE optionnelle
 * n'est retenue que si l'étudiant l'a choisie (choix validé dans son groupe d'options).
 */
class MoteurResultatsService
{
    public function __construct(private readonly RegleEvaluationService $configurations) {}

    /**
     * @param  string  $periode  S1…S6 (semestre du niveau du programme) ou ANNEE
     * @param  string  $session  principale | controle
     */
    public function calculer(Etudiant $etudiant, Programme $programme, string $periode, RegleAcademique $version, string $session = 'principale'): NoeudResultat
    {
        $p = ParametresAcademiques::depuis($version->parametres);
        $programme->loadMissing(['unites.matieres.matiere', 'unites.matieres.regles.composante']);
        $semestres = $programme->niveau->semestres();
        $saisies = $this->contexte($etudiant, $programme, $session);

        if ($periode === 'ANNEE') {
            return $this->calculerAnnee($programme, $semestres, $saisies, $p);
        }

        $numero = (int) substr($periode, 1);

        if (! str_starts_with($periode, 'S') || ! in_array($numero, $semestres, true)) {
            throw new InvalidArgumentException("Période {$periode} hors du niveau {$programme->niveau->value}.");
        }

        return $this->calculerSemestre($programme, $numero, $saisies, $p);
    }

    /**
     * Périodes calculables d'un programme.
     *
     * @return list<string>
     */
    public function periodes(Programme $programme): array
    {
        return [...array_map(fn (int $s) => "S{$s}", $programme->niveau->semestres()), 'ANNEE'];
    }

    /**
     * Données officielles de l'étudiant pour ce programme : saisies publiées de la session principale, saisies publiées
     * de contrôle (session « controle » seulement), capitalisations approuvées reconnues, groupes et choix validés.
     *
     * @return array{saisies: Collection<array-key, Collection<int, SaisieNote>>, controle: Collection<array-key, SaisieNote>, capitalisations: Collection<array-key, UeCapitalisee>, groupes: array<int, GroupeOption>, choix: list<int>}
     */
    private function contexte(Etudiant $etudiant, Programme $programme, string $session): array
    {
        $ids = $programme->unites->flatMap->matieres->pluck('id');
        $requete = fn (bool $controle) => SaisieNote::query()
            ->where('etudiant_id', $etudiant->id)
            ->whereHas('feuille', fn ($q) => $q->whereIn('statut', [StatutFeuille::Publiee->value, StatutFeuille::Verrouillee->value])->whereIn('programme_matiere_id', $ids)
                ->when($controle, fn ($q) => $q->whereNotNull('session_controle_id'), fn ($q) => $q->whereNull('session_controle_id')))
            // Une note de contrôle ne compte que pour un étudiant dont l'inscription à cette épreuve est active.
            ->when($controle, fn ($q) => $q->whereExists(fn ($sub) => $sub->selectRaw('1')->from('inscriptions_controle as ic')
                ->join('feuilles_notes as fc', fn ($j) => $j->on('fc.session_controle_id', '=', 'ic.session_controle_id')->on('fc.programme_matiere_id', '=', 'ic.programme_matiere_id'))
                ->whereColumn('fc.id', 'saisies_notes.feuille_notes_id')->whereColumn('ic.etudiant_id', 'saisies_notes.etudiant_id')
                ->where('ic.statut', InscriptionControle::INSCRITE)))
            ->with('feuille:id,programme_matiere_id,session_controle_id,type,libelle,statut,publiee_le')
            ->orderBy('id')
            ->get()
            ->toBase();

        $groupes = [];

        foreach (GroupeOption::query()->with('unites:id')->where('programme_id', $programme->id)->get() as $groupe) {
            foreach ($groupe->unites as $unite) {
                $groupes[$unite->id] = $groupe;
            }
        }

        return [
            'saisies' => $requete(false)->groupBy(fn (SaisieNote $s) => $s->feuille->programme_matiere_id),
            'controle' => $session === 'controle' ? $requete(true)->keyBy(fn (SaisieNote $s) => $s->feuille->programme_matiere_id) : collect(),
            'capitalisations' => UeCapitalisee::query()->with('anneeUniversitaire:id,libelle')->where('etudiant_id', $etudiant->id)
                ->where('statut', StatutCapitalisation::Approuvee->value)->whereIn('ue_reconnue_id', $programme->unites->pluck('id'))
                ->get()->toBase()->keyBy('ue_reconnue_id'),
            'groupes' => $groupes,
            'choix' => array_values(array_map('intval', ChoixOption::query()->where('etudiant_id', $etudiant->id)->where('statut', StatutChoixOption::Valide->value)
                ->whereIn('groupe_option_id', collect($groupes)->pluck('id')->unique())->pluck('unite_enseignement_id')->all())),
        ];
    }

    /**
     * UE retenues d'un semestre : une UE optionnelle d'un groupe n'est retenue que si l'étudiant l'a choisie.
     *
     * @param  array{saisies: Collection<array-key, Collection<int, SaisieNote>>, controle: Collection<array-key, SaisieNote>, capitalisations: Collection<array-key, UeCapitalisee>, groupes: array<int, GroupeOption>, choix: list<int>}  $ctx
     * @return Collection<int, UniteEnseignement>
     */
    private function unitesRetenues(Programme $programme, int $numero, array $ctx): Collection
    {
        return $programme->unites->where('semestre', $numero)->sortBy('code')
            ->reject(fn (UniteEnseignement $u) => $u->optionnelle && isset($ctx['groupes'][$u->id]) && ! in_array($u->id, $ctx['choix'], true))
            ->values()->toBase();
    }

    /**
     * @param  list<int>  $semestres
     * @param  array{saisies: Collection<array-key, Collection<int, SaisieNote>>, controle: Collection<array-key, SaisieNote>, capitalisations: Collection<array-key, UeCapitalisee>, groupes: array<int, GroupeOption>, choix: list<int>}  $saisies
     */
    private function calculerAnnee(Programme $programme, array $semestres, array $saisies, ParametresAcademiques $p): NoeudResultat
    {
        $annee = new NoeudResultat('annee', 'ANNEE', 'Année '.$programme->niveau->value);
        $poids = [];

        foreach ($semestres as $numero) {
            $semestre = $this->calculerSemestre($programme, $numero, $saisies, $p);
            $credits = $this->unitesRetenues($programme, $numero, $saisies)->sum(fn (UniteEnseignement $u) => (int) $u->credits);
            $poids[] = [$semestre, match ($p->ponderationAnnee) {
                'semestres_egaux' => new Fraction(1),
                'credits' => $credits > 0 ? new Fraction($credits) : null,
                default => null,
            }];
        }

        $this->ponderer($annee, $poids, $p->ponderationAnnee, 'ponderation_annee (D03)', $p);

        if ($annee->statut !== NoeudResultat::CALCULE || ! $this->regleDecisionDefinie($annee, $p)) {
            return $annee;
        }

        $tousValides = collect($annee->enfants)->every(fn (NoeudResultat $s) => $s->decision === NoeudResultat::VALIDEE);
        $atteint = $this->atteintSeuil($annee, $p);

        if ($tousValides) {
            $annee->decision = NoeudResultat::VALIDEE;
        } elseif ($p->compensation === 'annee' && $atteint) {
            $annee->decision = NoeudResultat::VALIDEE_COMPENSATION;
            $annee->explication[] = 'Année validée par compensation annuelle entre toutes les unités (moyenne annuelle ≥ seuil).';
            $this->marquerCompensees($annee);
        } elseif ($p->compensation === 'annee' || collect($annee->enfants)->every(fn (NoeudResultat $s) => $s->decision !== NoeudResultat::NON_DETERMINEE)) {
            $annee->decision = NoeudResultat::NON_VALIDEE;
        }

        $this->attribuerMention($annee, $p);

        return $annee;
    }

    /**
     * @param  array{saisies: Collection<array-key, Collection<int, SaisieNote>>, controle: Collection<array-key, SaisieNote>, capitalisations: Collection<array-key, UeCapitalisee>, groupes: array<int, GroupeOption>, choix: list<int>}  $saisies
     */
    private function calculerSemestre(Programme $programme, int $numero, array $saisies, ParametresAcademiques $p): NoeudResultat
    {
        $semestre = new NoeudResultat('semestre', "S{$numero}", "Semestre {$numero}");
        $unites = $this->unitesRetenues($programme, $numero, $saisies);
        $choixManquants = [];

        foreach (collect($saisies['groupes'])->where('semestre', $numero)->unique('id') as $groupe) {
            $choisis = $groupe->unites->pluck('id')->intersect($saisies['choix'])->count();

            if ($choisis !== $groupe->nombre_choix) {
                $choixManquants[] = "« {$groupe->libelle} » : {$choisis} choix validé(s) sur {$groupe->nombre_choix}";
            }
        }

        if ($unites->isEmpty()) {
            return $semestre->nonCalculable("Aucune unité d'enseignement au semestre {$numero}.");
        }

        $poids = [];

        foreach ($unites as $unite) {
            $ue = $this->calculerUe($unite, $saisies, $p);
            $valeur = match ($p->ponderationSemestre) {
                'coefficient' => $unite->coefficient === null ? null : Fraction::depuisDecimal((string) $unite->coefficient),
                'credits' => $unite->credits === null ? null : new Fraction($unite->credits),
                default => null,
            };
            $poids[] = [$ue, $valeur];
        }

        $this->ponderer($semestre, $poids, $p->ponderationSemestre, 'ponderation_semestre (D03)', $p);

        if ($choixManquants !== []) {
            $semestre->manquants = [...$semestre->manquants, ...$choixManquants];

            return $semestre->nonCalculable('Choix d\'UE optionnelles incomplet (D-OPT-01) : '.implode(' ; ', $choixManquants).'.');
        }

        if ($semestre->statut !== NoeudResultat::CALCULE || ! $this->regleDecisionDefinie($semestre, $p)) {
            return $semestre;
        }

        $toutesValidees = collect($semestre->enfants)->every(fn (NoeudResultat $u) => $u->decision === NoeudResultat::VALIDEE);

        if ($toutesValidees) {
            $semestre->decision = NoeudResultat::VALIDEE;
        } elseif ($p->compensation === 'semestre') {
            if ($this->atteintSeuil($semestre, $p)) {
                $semestre->decision = NoeudResultat::VALIDEE_COMPENSATION;
                $semestre->explication[] = 'Semestre validé par compensation entre ses unités (moyenne du semestre ≥ seuil).';
                $this->marquerCompensees($semestre);
            } else {
                $semestre->decision = NoeudResultat::NON_VALIDEE;
            }
        } elseif ($p->compensation === 'annee') {
            $semestre->explication[] = 'Décision reportée à l\'année (compensation annuelle).';
        } else {
            $semestre->decision = NoeudResultat::NON_VALIDEE;
        }

        return $semestre;
    }

    /**
     * @param  array{saisies: Collection<array-key, Collection<int, SaisieNote>>, controle: Collection<array-key, SaisieNote>, capitalisations: Collection<array-key, UeCapitalisee>, groupes: array<int, GroupeOption>, choix: list<int>}  $saisies
     */
    private function calculerUe(UniteEnseignement $unite, array $saisies, ParametresAcademiques $p): NoeudResultat
    {
        $ue = new NoeudResultat('ue', $unite->code, $unite->intitule);
        $ue->ref = $unite->id;
        $ue->poids = $unite->coefficient;
        $capitalisee = $saisies['capitalisations']->get($unite->id);

        if ($capitalisee !== null) {
            // D-CAP : UE reconnue par une décision approuvée ; le résultat d'origine (figé) est reporté tel quel.
            $ue->moyenne = Fraction::depuisTexte($capitalisee->moyenne_exacte);
            $ue->publiee = $p->arrondir($ue->moyenne);
            $ue->decision = NoeudResultat::VALIDEE;
            $ue->entrees[] = ['capitalisation' => $capitalisee->id, 'ue_origine' => $capitalisee->code_ue, 'annee' => $capitalisee->anneeUniversitaire?->libelle, 'moyenne' => $capitalisee->moyenne];
            $ue->explication[] = "UE capitalisée : {$capitalisee->code_ue} acquise en ".($capitalisee->anneeUniversitaire->libelle)." (moyenne exacte {$capitalisee->moyenne_exacte}), reconnue par la décision n° {$capitalisee->id}.";

            return $ue;
        }

        $poids = [];

        foreach ($unite->matieres->sortBy('ordre') as $pm) {
            $ecue = $this->calculerEcue($pm, $saisies['saisies']->get($pm->id, collect()), $saisies['controle']->get($pm->id), $p);
            $valeur = match ($p->ponderationUe) {
                'coefficient' => $pm->coefficient === null ? null : Fraction::depuisDecimal((string) $pm->coefficient),
                'credits' => $pm->credits === null ? null : new Fraction($pm->credits),
                default => null,
            };
            $poids[] = [$ecue, $valeur];
        }

        if ($poids === []) {
            return $ue->nonCalculable('Unité sans ECUE.');
        }

        $this->ponderer($ue, $poids, $p->ponderationUe, 'ponderation_ue (D03)', $p);

        if ($unite->optionnelle && ! isset($saisies['groupes'][$unite->id])) {
            // D07 : UE optionnelle hors de tout groupe d'options ; la moyenne reste visible, l'UE n'entre dans aucun total.
            return $ue->nonCalculable('Unité optionnelle hors de tout groupe d\'options : la règle de choix n\'est pas définie (D07).');
        }

        if ($ue->statut === NoeudResultat::CALCULE && $this->regleDecisionDefinie($ue, $p)) {
            $ue->decision = $this->atteintSeuil($ue, $p) ? NoeudResultat::VALIDEE : NoeudResultat::NON_VALIDEE;
        }

        return $ue;
    }

    /**
     * @param  Collection<int, SaisieNote>  $saisies  saisies publiées de cet ECUE (session principale)
     * @param  SaisieNote|null  $controle  saisie publiée de la session de contrôle (session « controle » seulement)
     */
    private function calculerEcue(ProgrammeMatiere $pm, Collection $saisies, ?SaisieNote $controle, ParametresAcademiques $p): NoeudResultat
    {
        $ecue = new NoeudResultat('ecue', $pm->code_ecue ?? 'ECUE-'.$pm->id, $pm->matiere->intitule);
        $ecue->ref = $pm->id;

        foreach ($saisies as $s) {
            $ecue->entrees[] = [
                'feuille' => $s->feuille->libelle, 'type' => $s->feuille->type->value, 'statut' => $s->statut->value,
                'valeur' => $s->valeur, 'publiee_le' => $s->feuille->publiee_le?->toDateString(),
            ];
        }

        if ($controle !== null) {
            $ecue->entrees[] = ['feuille' => $controle->feuille->libelle, 'type' => $controle->feuille->type->value, 'statut' => $controle->statut->value, 'valeur' => $controle->valeur, 'publiee_le' => $controle->feuille->publiee_le?->toDateString(), 'session' => 'controle'];
        }

        if ($saisies->isEmpty() && $controle === null) {
            $ecue->statut = NoeudResultat::NON_EVALUE;
            $ecue->explication[] = 'Aucune évaluation publiée.';

            return $ecue;
        }

        if (! $this->configurations->estCalculable($pm)) {
            return $ecue->nonCalculable('Configuration d\'évaluation de l\'ECUE non vérifiée ou incomplète (pondérations totalisant 100).');
        }

        /** @var array<string, array{libelle: string, poids: Fraction}> $composantes */
        $composantes = [];

        foreach ($pm->regles as $regle) {
            $composantes[$regle->composante->code] = ['libelle' => $regle->composante->libelle, 'poids' => Fraction::depuisDecimal((string) $regle->poids) ?? Fraction::zero()];
        }

        if ($controle !== null && ($p->controleEffet === null || $p->controleComposante === null || $p->controleAbsence === null)) {
            return $ecue->nonCalculable('Note de contrôle publiée, mais son effet n\'est pas défini dans les règles (D-RESIT-02).');
        }

        if ($controle !== null && ! isset($composantes[(string) $p->controleComposante])) {
            return $ecue->nonCalculable("La composante de contrôle {$p->controleComposante} n'est pas pondérée dans cet ECUE : la note de contrôle ne peut pas s'y appliquer.");
        }

        $parComposante = [];

        foreach ($saisies as $s) {
            $type = $s->feuille->type->value;
            $code = $p->correspondance[$type] ?? null;

            if ($code === null) {
                return $ecue->nonCalculable("Le type de note {$type} n'est rattaché à aucune composante dans les règles (D02).");
            }

            if (! isset($composantes[$code])) {
                return $ecue->nonCalculable("La note « {$s->feuille->libelle} » ({$type} → {$code}) n'a pas de composante pondérée dans cet ECUE.");
            }

            $parComposante[$code][] = $s;
        }

        $somme = Fraction::zero();
        $total = Fraction::zero();

        foreach ($composantes as $code => $composante) {
            $items = collect($parComposante[$code] ?? []);

            if ($controle !== null && $code === $p->controleComposante) {
                if ($controle->statut === StatutSaisie::Note) {
                    $noteControle = Fraction::depuisDecimal((string) $controle->valeur) ?? Fraction::zero();
                    $principales = $items->where('statut', StatutSaisie::Note);
                    $principale = $principales->isEmpty() || $items->contains('statut', StatutSaisie::Absent) ? null
                        : $principales->reduce(fn (Fraction $acc, SaisieNote $s) => $acc->plus(Fraction::depuisDecimal((string) $s->valeur) ?? Fraction::zero()), Fraction::zero())->divisePar(new Fraction($principales->count()));
                    $moyenne = $p->controleEffet === 'meilleure_note' && $principale !== null && $principale->comparer($noteControle) > 0 ? $principale : $noteControle;
                    $somme = $somme->plus($moyenne->fois($composante['poids']));
                    $total = $total->plus($composante['poids']);
                    $ecue->explication[] = "{$composante['libelle']} ({$composante['poids']->arrondir(2)} %) : session de contrôle (".($p->controleEffet === 'remplace' ? 'la note de contrôle remplace la session principale' : 'meilleure des deux notes').") = {$moyenne->arrondir(3)}";

                    continue;
                }

                if ($p->controleAbsence === 'incomplet') {
                    $ecue->manquants[] = "{$composante['libelle']} : absence à la session de contrôle";

                    continue;
                }

                $ecue->explication[] = "{$composante['libelle']} : absent(e) à la session de contrôle, note de la session principale conservée.";
            }

            if ($items->isEmpty()) {
                $ecue->manquants[] = "{$composante['libelle']} : aucune note publiée";

                continue;
            }

            foreach ($items->where('statut', StatutSaisie::Absent) as $absent) {
                $ecue->manquants[] = "{$composante['libelle']} : absence à « {$absent->feuille->libelle} » (jamais convertie en zéro)";
            }

            if ($items->contains('statut', StatutSaisie::Dispense) && $p->dispense !== 'exclure_composante') {
                $libelle = $items->firstWhere('statut', StatutSaisie::Dispense)?->feuille->libelle;

                return $ecue->nonCalculable($p->dispense === null
                    ? "Dispense à « {$libelle} » : la règle de traitement des dispenses n'est pas définie (D04)."
                    : "Dispense à « {$libelle} » : les règles ne reconnaissent pas les dispenses (D04).");
            }

            $notes = $items->where('statut', StatutSaisie::Note)->values();

            if ($notes->isEmpty()) {
                if ($items->every(fn (SaisieNote $s) => $s->statut === StatutSaisie::Dispense)) {
                    $ecue->explication[] = "{$composante['libelle']} : dispense, composante exclue et poids restants renormalisés.";
                }

                continue;
            }

            if ($notes->count() > 1 && $p->combinaison === null) {
                return $ecue->nonCalculable("{$composante['libelle']} : plusieurs notes, mais leur combinaison n'est pas définie (D02).");
            }

            $moyenne = $notes->reduce(fn (Fraction $acc, SaisieNote $s) => $acc->plus(Fraction::depuisDecimal((string) $s->valeur) ?? Fraction::zero()), Fraction::zero())
                ->divisePar(new Fraction($notes->count()));

            $somme = $somme->plus($moyenne->fois($composante['poids']));
            $total = $total->plus($composante['poids']);
            $ecue->explication[] = "{$composante['libelle']} ({$composante['poids']->arrondir(2)} %) : moyenne de {$notes->count()} note(s) = {$moyenne->arrondir(3)}";
        }

        if ($ecue->manquants !== []) {
            $ecue->statut = NoeudResultat::INCOMPLET;
            $ecue->explication[] = 'Moyenne non calculée : évaluation incomplète.';

            return $ecue;
        }

        if ($total->estNul()) {
            return $ecue->nonCalculable('Toutes les composantes sont dispensées : aucune moyenne.');
        }

        $this->fixer($ecue, $somme->divisePar($total), $p);

        return $ecue;
    }

    /**
     * Moyenne pondérée des enfants ; le parent n'est « calcule » que si tous ses enfants le sont et ont un poids.
     *
     * @param  list<array{0: NoeudResultat, 1: Fraction|null}>  $enfants
     */
    private function ponderer(NoeudResultat $parent, array $enfants, ?string $base, string $parametre, ParametresAcademiques $p): void
    {
        foreach ($enfants as [$enfant, $poids]) {
            $enfant->poids = $poids === null ? null : $poids->arrondir(2);
            $enfant->basePoids = $base;
            $parent->enfants[] = $enfant;
            $parent->entrees[] = ['code' => $enfant->code, 'statut' => $enfant->statut, 'moyenne_exacte' => $enfant->moyenne === null ? null : (string) $enfant->moyenne, 'poids' => $enfant->poids];
        }

        if ($base === null) {
            $parent->nonCalculable("Pondération non définie dans les règles (paramètre {$parametre}).");

            return;
        }

        foreach ($enfants as [$enfant, $poids]) {
            if ($poids === null || $poids->estNul()) {
                $parent->nonCalculable("« {$enfant->code} » n'a pas de {$base} : la moyenne pondérée est impossible.");

                return;
            }
        }

        $parent->statut = NoeudResultat::statutAgrege(array_map(fn (array $e) => $e[0]->statut, $enfants));

        if ($parent->statut !== NoeudResultat::CALCULE) {
            foreach ($enfants as [$enfant]) {
                if ($enfant->statut !== NoeudResultat::CALCULE) {
                    $parent->manquants[] = "{$enfant->code} : {$enfant->statut}";
                }
            }
            $parent->explication[] = 'Moyenne non calculée : des éléments ne sont pas calculés.';

            return;
        }

        $somme = Fraction::zero();
        $total = Fraction::zero();

        foreach ($enfants as [$enfant, $poids]) {
            /** @var Fraction $moyenne */
            $moyenne = $enfant->moyenne;
            $somme = $somme->plus($moyenne->fois($poids));
            $total = $total->plus($poids);
        }

        $parent->explication[] = "Moyenne pondérée par {$base} de ".count($enfants).' élément(s).';
        $this->fixer($parent, $somme->divisePar($total), $p);
    }

    private function fixer(NoeudResultat $noeud, Fraction $moyenne, ParametresAcademiques $p): void
    {
        $noeud->statut = NoeudResultat::CALCULE;
        $noeud->moyenne = $moyenne;
        $noeud->publiee = $p->arrondir($moyenne);
    }

    private function regleDecisionDefinie(NoeudResultat $noeud, ParametresAcademiques $p): bool
    {
        if ($p->seuilValidation === null || $p->compensation === null) {
            $noeud->explication[] = 'Décision non déterminée : seuil de validation ou règle de compensation non définis (D04).';

            return false;
        }

        return true;
    }

    /**
     * Comparaison au seuil sur la valeur PUBLIÉE (arrondie) : la valeur affichée est celle qui est évaluée.
     */
    private function atteintSeuil(NoeudResultat $noeud, ParametresAcademiques $p): bool
    {
        return $noeud->publiee !== null && $p->seuilValidation !== null
            && $this->fractionPubliee($noeud->publiee)->comparer($p->seuilValidation) >= 0;
    }

    private function fractionPubliee(string $publiee): Fraction
    {
        $decimales = str_contains($publiee, '.') ? strlen(substr($publiee, strpos($publiee, '.') + 1)) : 0;

        return new Fraction((int) str_replace('.', '', $publiee), 10 ** $decimales);
    }

    private function marquerCompensees(NoeudResultat $noeud): void
    {
        foreach ($noeud->enfants as $enfant) {
            if ($enfant->decision === NoeudResultat::NON_VALIDEE || $enfant->decision === NoeudResultat::NON_DETERMINEE) {
                if ($enfant->statut === NoeudResultat::CALCULE) {
                    $enfant->decision = NoeudResultat::VALIDEE_COMPENSATION;
                }
            }

            if ($enfant->niveau === 'semestre') {
                $this->marquerCompensees($enfant);
            }
        }
    }

    private function attribuerMention(NoeudResultat $noeud, ParametresAcademiques $p): void
    {
        if ($noeud->publiee === null || ! in_array($noeud->decision, [NoeudResultat::VALIDEE, NoeudResultat::VALIDEE_COMPENSATION], true)) {
            return;
        }

        $noeud->mention = $p->mention($this->fractionPubliee($noeud->publiee));
    }
}
