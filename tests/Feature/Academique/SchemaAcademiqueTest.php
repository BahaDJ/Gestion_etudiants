<?php

use App\Models\AffectationEnseignant;
use App\Models\AnneeUniversitaire;
use App\Models\ComposanteEvaluation;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Exécute une écriture censée être refusée par la base et retourne le SQLSTATE obtenu
 * (23001 : suppression refusée par une clé étrangère RESTRICT, comme dans les tests existants).
 * Chaque tentative s'exécute dans un SAVEPOINT : la transaction du test reste utilisable ensuite.
 */
function sqlStateSchemaAcad(Closure $ecriture): ?string
{
    try {
        DB::transaction($ecriture);
    } catch (QueryException $exception) {
        return $exception->getCode();
    }

    return null;
}

it('seeds the two assessment component types found in the documents', function (): void {
    expect(ComposanteEvaluation::query()->pluck('code')->sort()->values()->all())
        ->toBe(['CONTROLE_CONTINU', 'EXAMEN_FINAL']);
});

it('does not create any specialty or academic year by itself', function (): void {
    expect(Specialite::query()->count())->toBe(0)
        ->and(AnneeUniversitaire::query()->count())->toBe(0);
});

it('rejects a program level other than L1, L2 and L3', function (): void {
    $inserer = fn (string $niveau) => DB::table('programmes')->insert([
        'niveau' => $niveau, 'statut' => 'brouillon', 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(sqlStateSchemaAcad(fn () => $inserer('L4')))->toBe('23514')
        ->and(sqlStateSchemaAcad(fn () => $inserer('M1')))->toBe('23514')
        ->and(sqlStateSchemaAcad(fn () => $inserer('L3')))->toBeNull();
});

it('rejects an unknown program status', function (): void {
    expect(sqlStateSchemaAcad(fn () => DB::table('programmes')->insert([
        'niveau' => 'L1', 'statut' => 'officiel', 'created_at' => now(), 'updated_at' => now(),
    ])))->toBe('23514');
});

it('refuses a validated program without specialty or academic year but accepts a draft', function (): void {
    expect(sqlStateSchemaAcad(fn () => Programme::factory()->brouillon()->create(['statut' => 'valide'])))->toBe('23514');

    $brouillon = Programme::factory()->brouillon()->create();
    expect($brouillon->exists)->toBeTrue()->and($brouillon->specialite_id)->toBeNull();
});

it('refuses two programs for the same specialty, year and level', function (): void {
    $programme = Programme::factory()->create();

    expect(sqlStateSchemaAcad(fn () => Programme::factory()->create([
        'specialite_id' => $programme->specialite_id,
        'annee_universitaire_id' => $programme->annee_universitaire_id,
        'niveau' => $programme->niveau,
    ])))->toBe('23505');
});

it('refuses an invalid academic year label or inverted dates', function (): void {
    expect(sqlStateSchemaAcad(fn () => AnneeUniversitaire::factory()->create(['libelle' => '2026/2027'])))->toBe('23514')
        ->and(sqlStateSchemaAcad(fn () => AnneeUniversitaire::factory()->create(['date_debut' => '2100-09-01', 'date_fin' => '2100-08-01'])))->toBe('23514');
});

it('refuses a semester outside 1..6 and non positive coefficients', function (): void {
    expect(sqlStateSchemaAcad(fn () => UniteEnseignement::factory()->create(['semestre' => 0])))->toBe('23514')
        ->and(sqlStateSchemaAcad(fn () => UniteEnseignement::factory()->create(['semestre' => 7])))->toBe('23514')
        ->and(sqlStateSchemaAcad(fn () => UniteEnseignement::factory()->create(['coefficient' => 0])))->toBe('23514')
        ->and(sqlStateSchemaAcad(fn () => ProgrammeMatiere::factory()->create(['coefficient' => 0])))->toBe('23514')
        ->and(sqlStateSchemaAcad(fn () => ProgrammeMatiere::factory()->create(['coefficient' => -1])))->toBe('23514');
});

it('refuses negative teaching hours', function (): void {
    foreach (['heures_cours', 'heures_td', 'heures_tp', 'heures_autres'] as $colonne) {
        expect(sqlStateSchemaAcad(fn () => ProgrammeMatiere::factory()->create([$colonne => -0.5])))->toBe('23514');
    }
});

it('stores unknown values as null and not as zero', function (): void {
    $configuration = ProgrammeMatiere::factory()->create([
        'heures_cours' => null, 'heures_td' => null, 'heures_tp' => null, 'credits' => null, 'coefficient' => null,
    ])->fresh();

    expect($configuration->heures_cours)->toBeNull()
        ->and($configuration->heures_td)->toBeNull()
        ->and($configuration->credits)->toBeNull()
        ->and($configuration->coefficient)->toBeNull();
});

it('keeps decimal coefficients and hours exactly', function (): void {
    $configuration = ProgrammeMatiere::factory()->create(['coefficient' => 1.5, 'heures_cours' => 10.5, 'heures_tp' => 31.5])->fresh();

    expect($configuration->coefficient)->toBe('1.50')
        ->and($configuration->heures_cours)->toBe('10.50')
        ->and($configuration->heures_tp)->toBe('31.50');
});

it('refuses an assessment weight outside ]0, 100]', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $composante = ComposanteEvaluation::query()->where('code', 'EXAMEN_FINAL')->firstOrFail();

    foreach (['0', '-5', '100.01'] as $poids) {
        expect(sqlStateSchemaAcad(fn () => $configuration->regles()->create([
            'composante_evaluation_id' => $composante->id, 'poids' => $poids,
        ])))->toBe('23514');
    }

    $configuration->regles()->create(['composante_evaluation_id' => $composante->id, 'poids' => '100']);
    expect($configuration->regles()->count())->toBe(1);
});

it('refuses the same assessment component twice on one configuration', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $composante = ComposanteEvaluation::query()->where('code', 'EXAMEN_FINAL')->firstOrFail();
    $configuration->regles()->create(['composante_evaluation_id' => $composante->id, 'poids' => '50']);

    expect(sqlStateSchemaAcad(fn () => $configuration->regles()->create([
        'composante_evaluation_id' => $composante->id, 'poids' => '50',
    ])))->toBe('23505');
});

it('allows the same ECUE code in several configurations (codes are not unique)', function (): void {
    $premiere = ProgrammeMatiere::factory()->create(['code_ecue' => 'ECUEF511']);
    $seconde = ProgrammeMatiere::factory()->create(['code_ecue' => 'ECUEF511']);

    expect(ProgrammeMatiere::query()->where('code_ecue', 'ECUEF511')->count())->toBe(2)
        ->and($premiere->matiere_id)->not->toBe($seconde->matiere_id);
});

it('refuses the same subject twice, or the same order twice, in one UE', function (): void {
    $configuration = ProgrammeMatiere::factory()->create(['ordre' => 1]);

    expect(sqlStateSchemaAcad(fn () => ProgrammeMatiere::factory()->create([
        'unite_enseignement_id' => $configuration->unite_enseignement_id, 'matiere_id' => $configuration->matiere_id, 'ordre' => 2,
    ])))->toBe('23505')
        ->and(sqlStateSchemaAcad(fn () => ProgrammeMatiere::factory()->create([
            'unite_enseignement_id' => $configuration->unite_enseignement_id, 'ordre' => 1,
        ])))->toBe('23505');
});

it('protects referenced academic records from deletion', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $unite = $configuration->unite;
    $programme = $unite->programme;

    expect(sqlStateSchemaAcad(fn () => $configuration->matiere->delete()))->toBe('23001')
        ->and(sqlStateSchemaAcad(fn () => $unite->delete()))->toBe('23001')
        ->and(sqlStateSchemaAcad(fn () => $programme->delete()))->toBe('23001')
        ->and(sqlStateSchemaAcad(fn () => $programme->specialite->delete()))->toBe('23001')
        ->and(sqlStateSchemaAcad(fn () => $programme->anneeUniversitaire->delete()))->toBe('23001');
});

it('protects a configuration referenced by teacher assignments or grades', function (): void {
    $affectation = AffectationEnseignant::factory()->create();

    expect(sqlStateSchemaAcad(fn () => $affectation->programmeMatiere->delete()))->toBe('23001')
        ->and(sqlStateSchemaAcad(fn () => $affectation->enseignant->delete()))->toBe('23001');
});

it('refuses an assignment ending before it starts', function (): void {
    expect(sqlStateSchemaAcad(fn () => AffectationEnseignant::factory()->create([
        'date_debut' => '2100-09-01', 'date_fin' => '2100-08-31',
    ])))->toBe('23514');
});

it('lets a subject exist without historical coefficient or teacher', function (): void {
    $matiere = Matiere::factory()->sansDonneesHistoriques()->create();

    expect($matiere->fresh()->coefficient)->toBeNull()->and($matiere->fresh()->enseignant_id)->toBeNull();
});

it('rejects overlapping assignments in the database when btree_gist is available', function (): void {
    $contrainte = DB::selectOne("SELECT 1 AS present FROM pg_constraint WHERE conname = 'affectations_enseignants_sans_chevauchement'");

    if ($contrainte === null) {
        $this->markTestSkipped('Extension btree_gist indisponible : le chevauchement est garanti par le service uniquement.');
    }

    $configuration = ProgrammeMatiere::factory()->create();
    AffectationEnseignant::factory()->create(['programme_matiere_id' => $configuration->id, 'date_debut' => '2100-09-01', 'date_fin' => '2101-01-31']);

    expect(sqlStateSchemaAcad(fn () => AffectationEnseignant::factory()->create([
        'programme_matiere_id' => $configuration->id, 'enseignant_id' => Enseignant::factory()->create()->id,
        'date_debut' => '2101-01-31', 'date_fin' => null,
    ])))->toBe('23P01');

    AffectationEnseignant::factory()->create([
        'programme_matiere_id' => $configuration->id, 'enseignant_id' => Enseignant::factory()->create()->id,
        'date_debut' => '2101-02-01', 'date_fin' => null,
    ]);
    expect($configuration->affectations()->count())->toBe(2);
});
