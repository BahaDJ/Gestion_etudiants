<?php

use App\Enums\StatutFeuille;
use App\Enums\StatutSaisie;
use App\Enums\TypeNote;
use App\Models\AffectationEnseignant;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\SaisieNote;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\CompteEnseignantService;
use App\Services\FeuilleNotesService;
use App\Services\NoteService;
use App\Services\RegleEvaluationService;
use App\Support\Centiemes;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

// Fixtures du moteur de calcul académique (partagées par plusieurs fichiers de tests).
require_once __DIR__.'/HelpersAcademiques.php';

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Exécute une opération SQL censée échouer et retourne son SQLSTATE
 * (23505 unicité, 23503 clé étrangère, 23514 CHECK, 23502 NOT NULL), ou null
 * si elle a réussi. L'opération est isolée dans un SAVEPOINT : sous PostgreSQL,
 * une erreur ferait sinon échouer toute la transaction englobante du test.
 */
function sqlState(Closure $operation): ?string
{
    try {
        DB::transaction($operation);
    } catch (QueryException $exception) {
        return (string) $exception->getCode();
    }

    return null;
}

/**
 * Contexte complet : programme validé, matière aux pondérations vérifiées, classe de deux étudiants,
 * enseignant lié avec une affectation en cours, administrateur académique.
 *
 * @return array{pm: ProgrammeMatiere, etudiants: list<Etudiant>, enseignant: User, admin: User}
 */
function contexteFeuille(bool $ponderationsVerifiees = true): array
{
    $programme = Programme::factory()->create();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id]);
    $pm = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id]);

    if ($ponderationsVerifiees) {
        app(RegleEvaluationService::class)->definir($pm, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);
    }

    $classe = Classe::factory()->create(['programme_id' => $programme->id]);
    $etudiants = [
        Etudiant::factory()->create(['classe_id' => $classe->id, 'nom' => 'Amri']),
        Etudiant::factory()->create(['classe_id' => $classe->id, 'nom' => 'Ben Salah']),
    ];

    $enseignant = User::factory()->enseignant()->create();
    $fiche = Enseignant::factory()->create();
    app(CompteEnseignantService::class)->lier($fiche, $enseignant);
    AffectationEnseignant::factory()->create(['programme_matiere_id' => $pm->id, 'enseignant_id' => $fiche->id, 'date_debut' => today()->subMonth(), 'date_fin' => null]);

    return ['pm' => $pm->fresh(), 'etudiants' => $etudiants, 'enseignant' => $enseignant, 'admin' => User::factory()->admin()->create()];
}

function feuilles(): FeuilleNotesService
{
    return app(FeuilleNotesService::class);
}

/**
 * Feuille complète, soumise par l'enseignant.
 *
 * @param  array{pm: ProgrammeMatiere, etudiants: list<Etudiant>, enseignant: User, admin: User}  $c
 */
function feuilleSoumise(array $c): FeuilleNotes
{
    test()->actingAs($c['enseignant']);
    $feuille = feuilles()->creer($c['pm'], TypeNote::DS, 'DS 1');
    feuilles()->enregistrerSaisies($feuille, [
        $c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '12,5'],
        $c['etudiants'][1]->id => ['statut' => 'absent', 'valeur' => ''],
    ]);

    return feuilles()->soumettre($feuille);
}

/**
 * Note officielle de matière de programme créée par le seul chemin autorisé : une feuille approuvée portant
 * la saisie correspondante, publiée par NoteService::enregistrer (comme FeuilleNotesService::publier).
 * Une valeur invalide ne reçoit pas de saisie : le contrôle de la valeur doit la refuser en premier.
 */
function noteViaFeuille(Etudiant $etudiant, ProgrammeMatiere $programmeMatiere, string|int|float $valeur, TypeNote $type = TypeNote::DS): Note
{
    $feuille = FeuilleNotes::query()->forceCreate([
        'programme_matiere_id' => $programmeMatiere->id, 'type' => $type, 'libelle' => 'Évaluation '.Str::random(8), 'statut' => StatutFeuille::Approuvee,
    ]);
    $centiemes = Centiemes::depuis($valeur);

    if ($centiemes !== null && $centiemes >= 0 && $centiemes <= 2000) {
        SaisieNote::query()->forceCreate(['feuille_notes_id' => $feuille->id, 'etudiant_id' => $etudiant->id, 'statut' => StatutSaisie::Note, 'valeur' => Centiemes::formater($centiemes, 2)]);
    }

    return app(NoteService::class)->enregistrer($etudiant, $programmeMatiere, $valeur, $type, $feuille);
}
