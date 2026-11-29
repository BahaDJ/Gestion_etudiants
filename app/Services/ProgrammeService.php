<?php

namespace App\Services;

use App\Enums\Niveau;
use App\Enums\RegimeEvaluation;
use App\Enums\StatutProgramme;
use App\Exceptions\ConflitAcademiqueException;
use App\Models\Classe;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use Illuminate\Database\QueryException;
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

        return $this->ecrire(fn (): Programme => Programme::query()->create(
            Arr::only($valides, self::CHAMPS_PROGRAMME) + ['statut' => StatutProgramme::Brouillon]
        ), 'niveau');
    }

    /**
     * Passe un programme à « valide » : exige spécialité et année, et au moins une UE.
     *
     * @throws ValidationException
     */
    public function valider(Programme $programme): Programme
    {
        return DB::transaction(function () use ($programme): Programme {
            $verrouille = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouille->specialite_id === null || $verrouille->annee_universitaire_id === null) {
                throw ValidationException::withMessages(['statut' => ['Un programme ne peut être validé que rattaché à une spécialité et à une année universitaire.']]);
            }

            if (! $verrouille->unites()->exists()) {
                throw ValidationException::withMessages(['statut' => ['Un programme sans unité d\'enseignement ne peut pas être validé.']]);
            }

            $verrouille->update(['statut' => StatutProgramme::Valide]);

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
        $valides = Validator::make($donnees, [
            'code' => ['required', 'string', 'max:30'],
            'intitule' => ['required', 'string', 'max:150'],
            'semestre' => ['required', 'integer', 'between:1,6'],
            'credits' => ['nullable', 'integer', 'min:0', 'max:60'],
            'coefficient' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99.99'],
            'optionnelle' => ['sometimes', 'boolean'],
            'regime' => ['nullable', Rule::enum(RegimeEvaluation::class)],
        ])->validate();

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

        $classe->update(['programme_id' => $programme->getKey()]);

        return $classe;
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
}
