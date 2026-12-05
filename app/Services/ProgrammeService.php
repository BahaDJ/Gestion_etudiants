<?php

namespace App\Services;

use App\Enums\Niveau;
use App\Enums\RegimeEvaluation;
use App\Enums\StatutProgramme;
use App\Exceptions\ConflitAcademiqueException;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gestion de la structure d'un programme : programme, UE, configuration des matières, rattachement des classes.
 *
 * Contrôles portés ici (et non par une contrainte de base, car ils traversent plusieurs tables) :
 * compatibilité semestre / niveau, programme « valide » seulement avec spécialité et année, programme
 * non « brouillon » exigé pour rattacher une classe, configuration verrouillée dès qu'une note la référence.
 */
class ProgrammeService
{
    public function __construct(private readonly JournalAuditService $journal) {}

    private const CHAMPS_PROGRAMME = ['specialite_id', 'annee_universitaire_id', 'niveau'];

    private const CHAMPS_UNITE = ['code', 'intitule', 'semestre', 'credits', 'coefficient', 'optionnelle', 'regime'];

    private const CHAMPS_MATIERE = [
        'ordre', 'code_ecue', 'heures_cours', 'heures_td', 'heures_tp', 'heures_autres', 'credits', 'coefficient', 'regime',
    ];

    /** Champs dont la modification changerait silencieusement des moyennes déjà calculées. */
    private const CHAMPS_VERROUILLES_PAR_LES_NOTES = ['coefficient', 'credits'];

    /**
     * Crée un programme en « brouillon » : la validation est une étape distincte (valider()).
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     */
    public function creer(array $donnees): Programme
    {
        $valides = Validator::make($donnees, [
            'niveau' => ['required', Rule::enum(Niveau::class)],
            'specialite_id' => ['nullable', 'integer', Rule::exists('specialites', 'id')->where('actif', true)],
            'annee_universitaire_id' => ['nullable', 'integer', Rule::exists('annees_universitaires', 'id')],
        ])->validate();

        return $this->ecrire(function () use ($valides): Programme {
            $programme = Programme::query()->create(Arr::only($valides, self::CHAMPS_PROGRAMME) + ['statut' => StatutProgramme::Brouillon]);
            $this->journal->enregistrer('programme.cree', $programme, ['niveau' => $programme->niveau->value]);

            return $programme;
        }, 'niveau');
    }

    /**
     * Fait suivre au programme une transition du cycle de vie (D17) : brouillon → en revue → (à corriger)
     * → approuvé → actif (« valide ») → archivé. Chaque transition est journalisée.
     *
     * @throws ValidationException
     */
    public function changerStatut(Programme $programme, StatutProgramme $cible, ?string $motif = null): Programme
    {
        return DB::transaction(function () use ($programme, $cible, $motif): Programme {
            $verrouille = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();
            $ancien = $verrouille->statut;

            if (! $ancien->peutPasserA($cible)) {
                throw ValidationException::withMessages(['statut' => ["Transition impossible : « {$ancien->libelle()} » → « {$cible->libelle()} »."]]);
            }

            if ($cible === StatutProgramme::ACorriger && blank($motif)) {
                throw ValidationException::withMessages(['motif' => ['Le motif est obligatoire pour demander une correction.']]);
            }

            if (in_array($cible, [StatutProgramme::Approuve, StatutProgramme::Valide], true)) {
                $this->verifierCompletude($verrouille);
            }

            if ($cible === StatutProgramme::Archive && Inscription::query()->where('programme_id', $verrouille->id)->where('statut', 'active')->exists()) {
                throw ValidationException::withMessages(['statut' => ['Ce programme a encore des inscriptions actives : il ne peut pas être archivé.']]);
            }

            $verrouille->update(['statut' => $cible]);
            $this->journal->enregistrer('programme.statut', $verrouille, ['de' => $ancien->value, 'vers' => $cible->value, 'motif' => $motif]);

            return $verrouille;
        });
    }

    /**
     * Copie un programme (UE, ECUE, règles d'évaluation) vers une année universitaire, en nouveau brouillon
     * indépendant (D01). Le programme source n'est jamais modifié.
     *
     * @param  array{annee_universitaire_id: int|string, specialite_id?: int|string|null}  $donnees  Données validées (DupliquerProgrammeRequest).
     *
     * @throws ValidationException
     */
    public function dupliquer(Programme $source, array $donnees): Programme
    {
        $annee = AnneeUniversitaire::query()->findOrFail((int) $donnees['annee_universitaire_id']);
        $specialiteId = filled($donnees['specialite_id'] ?? null) ? (int) $donnees['specialite_id'] : $source->specialite_id;

        return $this->ecrire(function () use ($source, $annee, $specialiteId): Programme {
            $copie = Programme::query()->create([
                'specialite_id' => $specialiteId,
                'annee_universitaire_id' => $annee->id,
                'niveau' => $source->niveau,
                'statut' => StatutProgramme::Brouillon,
                'intitule_source' => $source->intitule_source,
                'source_document' => $source->source_document,
                'programme_source_id' => $source->id,
            ]);

            // replicate() copie les attributs bruts : passer par create() réencoderait les colonnes JSON (anomalies…).
            foreach ($source->unites()->with('matieres.regles')->get() as $unite) {
                $nouvelleUnite = $unite->replicate()->setRelations([]);
                $nouvelleUnite->programme_id = $copie->id;
                $nouvelleUnite->save();

                foreach ($unite->matieres as $configuration) {
                    $nouvelleConfiguration = $configuration->replicate()->setRelations([]);
                    $nouvelleConfiguration->unite_enseignement_id = $nouvelleUnite->id;
                    $nouvelleConfiguration->save();

                    foreach ($configuration->regles as $regle) {
                        $nouvelleConfiguration->regles()->create(Arr::only($regle->getAttributes(), ['composante_evaluation_id', 'poids']));
                    }
                }
            }

            $this->journal->enregistrer('programme.duplique', $copie, ['source_id' => $source->id, 'annee' => $annee->libelle]);

            return $copie;
        }, 'annee_universitaire_id');
    }

    /**
     * Activation directe par un administrateur unique (workflow initial provisoire, D17) : depuis
     * « brouillon », « à corriger » ou « approuvé » ; seulement depuis « approuvé » si
     * scolarite.programmes.revue_obligatoire est activé. Exige spécialité, année et au moins une UE.
     *
     * @throws ValidationException
     */
    public function valider(Programme $programme): Programme
    {
        return DB::transaction(function () use ($programme): Programme {
            $verrouille = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();

            $depuis = config('scolarite.programmes.revue_obligatoire') ? [StatutProgramme::Approuve] : [StatutProgramme::Brouillon, StatutProgramme::ACorriger, StatutProgramme::Approuve];

            if (! in_array($verrouille->statut, $depuis, true)) {
                throw ValidationException::withMessages(['statut' => ["Un programme « {$verrouille->statut->libelle()} » ne peut pas être activé directement."]]);
            }

            $this->verifierCompletude($verrouille);
            $ancien = $verrouille->statut;
            $verrouille->update(['statut' => StatutProgramme::Valide]);
            $this->journal->enregistrer('programme.statut', $verrouille, ['de' => $ancien->value, 'vers' => StatutProgramme::Valide->value, 'motif' => 'Activation directe (approbateur unique)']);

            return $verrouille;
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     */
    public function ajouterUnite(Programme $programme, array $donnees): UniteEnseignement
    {
        $valides = Validator::make($donnees, $this->reglesUnite(requis: true))->validate();

        $this->verifierStructureModifiable($programme);

        if (! $programme->niveau->accepteSemestre((int) $valides['semestre'])) {
            throw ValidationException::withMessages([
                'semestre' => ["Le semestre {$valides['semestre']} n'appartient pas au niveau {$programme->niveau->value}."],
            ]);
        }

        return $this->ecrire(fn (): UniteEnseignement => $programme->unites()->create(Arr::only($valides, self::CHAMPS_UNITE)), 'code');
    }

    /**
     * Ajoute une matière (ECUE) à une UE. Aucune évaluation n'est supposée : evaluation_statut = « absent ».
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     */
    public function ajouterMatiere(UniteEnseignement $unite, Matiere $matiere, array $donnees): ProgrammeMatiere
    {
        $valides = Validator::make($donnees, $this->reglesMatiere(requis: true))->validate();
        $this->verifierStructureModifiable($unite->programme);

        return $this->ecrire(fn (): ProgrammeMatiere => ProgrammeMatiere::query()->create(
            Arr::only($valides, self::CHAMPS_MATIERE) + [
                'unite_enseignement_id' => $unite->getKey(),
                'matiere_id' => $matiere->getKey(),
            ]
        ), 'matiere_id');
    }

    /**
     * Modifie la configuration d'une matière. Le coefficient et les crédits ne peuvent plus changer
     * dès qu'une note référence la configuration (les moyennes passées ne doivent pas bouger).
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     * @throws ConflitAcademiqueException
     */
    public function modifierMatiere(ProgrammeMatiere $programmeMatiere, array $donnees): ProgrammeMatiere
    {
        $valides = Validator::make($donnees, $this->reglesMatiere(requis: false))->validate();
        $modifications = Arr::only($valides, self::CHAMPS_MATIERE);
        $this->verifierStructureModifiable($programmeMatiere->unite->programme);

        return DB::transaction(function () use ($programmeMatiere, $modifications): ProgrammeMatiere {
            $verrouillee = ProgrammeMatiere::query()->whereKey($programmeMatiere->getKey())->lockForUpdate()->firstOrFail();

            $verrouillees = array_intersect_key($modifications, array_flip(self::CHAMPS_VERROUILLES_PAR_LES_NOTES));
            $nombreDeNotes = $verrouillees === [] ? 0 : $verrouillee->notes()->count();

            if ($nombreDeNotes > 0) {
                throw ConflitAcademiqueException::configurationVerrouillee($nombreDeNotes);
            }

            $verrouillee->update($modifications);

            return $verrouillee;
        });
    }

    /**
     * Modifie l'identité d'un programme (niveau, spécialité, année). Le niveau ne peut pas changer si des UE
     * ont un semestre qui n'appartient pas au nouveau niveau. L'unicité (spécialité, année, niveau) reste
     * garantie par l'index programmes_specialite_annee_niveau_unique.
     *
     * @param  array<string, mixed>  $donnees
     * @return list<string> Champs réellement modifiés.
     *
     * @throws ValidationException
     */
    public function modifierInformations(Programme $programme, array $donnees): array
    {
        $valides = Validator::make($donnees, [
            'niveau' => ['sometimes', 'required', Rule::enum(Niveau::class)],
            'specialite_id' => ['sometimes', 'nullable', 'integer', Rule::exists('specialites', 'id')->where(
                fn ($q) => $q->where('actif', true)->orWhere('id', $programme->specialite_id)
            )],
            'annee_universitaire_id' => ['sometimes', 'nullable', 'integer', Rule::exists('annees_universitaires', 'id')],
        ])->validate();

        $this->verifierStructureModifiable($programme);
        $programme->fill(Arr::only($valides, self::CHAMPS_PROGRAMME));

        if ($programme->isDirty('niveau')) {
            $horsNiveau = $programme->unites()->whereNotIn('semestre', $programme->niveau->semestres())->pluck('code')->all();

            if ($horsNiveau !== []) {
                throw ValidationException::withMessages(['niveau' => ['Ces UE ont un semestre hors du niveau '.$programme->niveau->value.' : '.implode(', ', $horsNiveau).'.']]);
            }
        }

        $champs = array_keys($programme->getDirty());

        try {
            $programme->save();
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages(['niveau' => ['Un programme existe déjà pour cette spécialité, cette année universitaire et ce niveau.']]);
            }

            throw $exception;
        }

        return $champs;
    }

    /**
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     */
    public function modifierUnite(UniteEnseignement $unite, array $donnees): UniteEnseignement
    {
        $valides = Validator::make($donnees, $this->reglesUnite(requis: false))->validate();
        $this->verifierStructureModifiable($unite->programme);

        if (isset($valides['semestre']) && ! $unite->programme->niveau->accepteSemestre((int) $valides['semestre'])) {
            throw ValidationException::withMessages([
                'semestre' => ["Le semestre {$valides['semestre']} n'appartient pas au niveau {$unite->programme->niveau->value}."],
            ]);
        }

        return $this->ecrire(function () use ($unite, $valides): UniteEnseignement {
            $unite->update(Arr::only($valides, self::CHAMPS_UNITE));

            return $unite;
        }, 'code');
    }

    /**
     * Supprime une UE vide. Une UE qui contient des matières n'est jamais supprimée en cascade.
     *
     * @throws ValidationException
     */
    public function supprimerUnite(UniteEnseignement $unite): void
    {
        $this->verifierStructureModifiable($unite->programme);

        DB::transaction(function () use ($unite): void {
            $verrouillee = UniteEnseignement::query()->whereKey($unite->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouillee->matieres()->exists()) {
                throw ValidationException::withMessages(['unite' => ['Cette UE contient des matières : retirez-les d\'abord.']]);
            }

            $verrouillee->delete();
        });
    }

    /**
     * Retire une matière (ECUE) d'une UE, avec ses règles d'évaluation (qui n'existent que pour elle).
     * Refusé dès qu'une note ou une affectation d'enseignant la référence : l'historique n'est jamais supprimé.
     *
     * @return int Nombre de règles d'évaluation supprimées avec la matière.
     *
     * @throws ValidationException
     */
    public function retirerMatiere(ProgrammeMatiere $programmeMatiere): int
    {
        $this->verifierStructureModifiable($programmeMatiere->unite->programme);

        return DB::transaction(function () use ($programmeMatiere): int {
            $verrouillee = ProgrammeMatiere::query()->whereKey($programmeMatiere->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouillee->notes()->exists()) {
                throw ValidationException::withMessages(['ecue' => ['Des notes sont rattachées à cette matière : elle ne peut pas être retirée.']]);
            }

            if ($verrouillee->affectations()->exists()) {
                throw ValidationException::withMessages(['ecue' => ['Des affectations d\'enseignants référencent cette matière : elle ne peut pas être retirée.']]);
            }

            $regles = $verrouillee->regles()->delete();
            $verrouillee->delete();

            return (int) $regles;
        });
    }

    /**
     * Rattache une classe à un programme. Un programme « brouillon » (par exemple issu de l'import des
     * fiches) ne peut pas recevoir de classe : il n'est pas officiel.
     *
     * @throws ValidationException
     */
    public function rattacherClasse(Classe $classe, Programme $programme): Classe
    {
        if (! $programme->estValide()) {
            throw ValidationException::withMessages(['programme_id' => ['Seul un programme validé peut recevoir une classe.']]);
        }

        return DB::transaction(function () use ($classe, $programme): Classe {
            $classe->update(['programme_id' => $programme->getKey()]);

            // Les inscriptions actives ouvertes avant le rattachement, pour l'année du programme, reçoivent ce programme.
            Inscription::query()->where('classe_id', $classe->getKey())->where('statut', 'active')
                ->whereNull('programme_id')->where('annee_universitaire_id', $programme->annee_universitaire_id)
                ->update(['programme_id' => $programme->getKey()]);

            $this->journal->enregistrer('classe.programme_rattache', $classe, ['programme_id' => $programme->getKey()]);

            return $classe;
        });
    }

    /**
     * @throws ValidationException
     */
    private function verifierCompletude(Programme $programme): void
    {
        if ($programme->specialite_id === null || $programme->annee_universitaire_id === null) {
            throw ValidationException::withMessages(['statut' => ['Un programme ne peut être validé que rattaché à une spécialité et à une année universitaire.']]);
        }

        if (! $programme->unites()->exists()) {
            throw ValidationException::withMessages(['statut' => ['Un programme sans unité d\'enseignement ne peut pas être validé.']]);
        }
    }

    /**
     * Un programme en revue, approuvé ou archivé a une structure figée (D17).
     *
     * @throws ValidationException
     */
    public function verifierStructureModifiable(Programme $programme): void
    {
        if (! $programme->statut->structureModifiable()) {
            throw ValidationException::withMessages(['statut' => ["La structure d'un programme « {$programme->statut->libelle()} » ne peut pas être modifiée."]]);
        }
    }

    /**
     * Règles d'un champ d'UE (« unite ») ou d'ECUE (« ecue ») : celles de l'éditeur, réutilisées pour valider
     * la valeur proposée par une correction D12.
     *
     * @return list<mixed>
     */
    public function reglesChamp(string $cibleType, string $champ): array
    {
        return ($cibleType === 'unite' ? $this->reglesUnite(requis: false) : $this->reglesMatiere(requis: false))[$champ] ?? [];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglesUnite(bool $requis): array
    {
        $presence = $requis ? ['required'] : ['sometimes', 'required'];

        return [
            'code' => [...$presence, 'string', 'max:30'],
            'intitule' => [...$presence, 'string', 'max:150'],
            'semestre' => [...$presence, 'integer', 'between:1,6'],
            'credits' => ['nullable', 'integer', 'min:0', 'max:60'],
            'coefficient' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99.99'],
            'optionnelle' => ['sometimes', 'boolean'],
            'regime' => ['nullable', Rule::enum(RegimeEvaluation::class)],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglesMatiere(bool $requis): array
    {
        $presence = $requis ? ['required'] : ['sometimes'];
        $heures = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999.99'];

        return [
            'ordre' => [...$presence, 'integer', 'min:1'],
            'code_ecue' => ['nullable', 'string', 'max:30'],
            'heures_cours' => $heures,
            'heures_td' => $heures,
            'heures_tp' => $heures,
            'heures_autres' => $heures,
            'credits' => ['nullable', 'integer', 'min:0', 'max:60'],
            'coefficient' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99.99'],
            'regime' => ['nullable', Rule::enum(RegimeEvaluation::class)],
        ];
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $ecriture
     * @return T
     */
    private function ecrire(\Closure $ecriture, string $champUnique): mixed
    {
        try {
            return DB::transaction($ecriture);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages([$champUnique => ['Cet enregistrement existe déjà.']]);
            }

            if ($exception->getCode() === '23503') {
                throw ValidationException::withMessages([$champUnique => ['Une référence fournie n\'existe pas.']]);
            }

            throw $exception;
        }
    }

    /**
     * Liste paginée des programmes (lecture) : filtres optionnels « niveau », « statut », « annee_universitaire_id »
     * et recherche « search » (spécialité ou intitulé source).
     *
     * @param  array<string, mixed>  $filtres  Filtres déjà validés (IndexProgrammeRequest).
     * @param  User  $lecteur  Limite la liste au périmètre du compte (coordinateur : programmes confiés).
     * @return LengthAwarePaginator<int, Programme>
     */
    public function paginer(array $filtres, User $lecteur): LengthAwarePaginator
    {
        return Programme::query()
            ->visiblesPar($lecteur)
            ->with(['specialite', 'anneeUniversitaire'])
            ->withCount('unites')
            ->when(filled($filtres['niveau'] ?? null), fn ($requete) => $requete->where('niveau', $filtres['niveau']))
            ->when(filled($filtres['statut'] ?? null), fn ($requete) => $requete->where('statut', $filtres['statut']))
            ->when(filled($filtres['annee_universitaire_id'] ?? null), fn ($requete) => $requete->where('annee_universitaire_id', (int) $filtres['annee_universitaire_id']))
            ->when(filled($filtres['search'] ?? null), function ($requete) use ($filtres): void {
                $motif = '%'.addcslashes(trim((string) $filtres['search']), '%_\\').'%';
                $requete->where(fn ($g) => $g->where('intitule_source', 'ilike', $motif)
                    ->orWhereHas('specialite', fn ($s) => $s->where('intitule', 'ilike', $motif)->orWhere('code', 'ilike', $motif)));
            })
            ->orderBy('niveau')
            ->orderBy('id')
            ->paginate((int) ($filtres['per_page'] ?? 15))
            ->withQueryString();
    }

    /**
     * Programme avec sa structure complète : unités, matières, règles d'évaluation.
     */
    public function charger(Programme $programme): Programme
    {
        return $programme->load([
            'specialite',
            'anneeUniversitaire',
            'unites' => fn ($requete) => $requete->orderBy('semestre')->orderBy('code'),
            'unites.matieres' => fn ($requete) => $requete->orderBy('ordre')->orderBy('id'),
            'unites.matieres.matiere',
            'unites.matieres.regles.composante',
        ]);
    }
}
