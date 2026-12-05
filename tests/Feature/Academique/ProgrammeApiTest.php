<?php

use App\Enums\Niveau;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\User;
use App\Services\Import\ImportProgrammeOfficielService;
use App\Services\RegleEvaluationService;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

it('lists programs with filters and pagination', function (): void {
    Programme::factory()->count(2)->create();
    Programme::factory()->niveau(Niveau::L3)->brouillon()->create();

    $this->getJson(route('api.programmes.index'))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['id', 'niveau', 'statut', 'specialite', 'annee_universitaire', 'unites_count']], 'links', 'meta']);

    $this->getJson(route('api.programmes.index', ['niveau' => 'L3']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.statut', 'brouillon');
    $this->getJson(route('api.programmes.index', ['statut' => 'valide']))->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(route('api.programmes.index', ['per_page' => 1]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 3);
});

it('rejects invalid filters', function (): void {
    $this->getJson(route('api.programmes.index', ['niveau' => 'L4']))->assertUnprocessable()->assertJsonValidationErrors(['niveau']);
    $this->getJson(route('api.programmes.index', ['statut' => 'officiel']))->assertUnprocessable()->assertJsonValidationErrors(['statut']);
    $this->getJson(route('api.programmes.index', ['per_page' => 1000]))->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
});

it('shows the full structure of an imported draft program with its review status', function (): void {
    (new ImportProgrammeOfficielService)->importer();
    $programme = Programme::query()->where('niveau', 'L3')->firstOrFail();

    $reponse = $this->getJson(route('api.programmes.show', $programme))
        ->assertOk()
        ->assertJsonPath('data.statut', 'brouillon')
        ->assertJsonPath('data.niveau', 'L3')
        ->assertJsonPath('data.specialite', null)
        ->assertJsonPath('data.annee_universitaire', null)
        ->assertJsonCount(6, 'data.unites')
        ->assertJsonStructure(['data' => ['unites' => [['code', 'intitule', 'semestre', 'credits', 'coefficient', 'optionnelle', 'statut_donnees', 'anomalies', 'source_document', 'matieres' => [['id', 'ordre', 'matiere' => ['id', 'intitule'], 'code_ecue', 'heures_cours', 'coefficient', 'evaluation_statut', 'regles_evaluation', 'anomalies']]]]]]);

    $uef530 = collect($reponse->json('data.unites'))->firstWhere('code', 'UEF530');
    // JSON n'a pas de type « décimal » : 1 et 1.0 sont le même nombre (PHP n'écrit pas « .0 » par défaut).
    expect($uef530['coefficient'])->toEqual(1.0)->and($uef530['statut_donnees'])->toBe('a_confirmer');

    $ueo510 = collect($reponse->json('data.unites'))->firstWhere('code', 'UEO510');
    expect($ueo510['coefficient'])->toBeNull();
});

it('does not expose internal import identifiers', function (): void {
    (new ImportProgrammeOfficielService)->importer();
    $programme = Programme::query()->firstOrFail();

    $texte = $this->getJson(route('api.programmes.show', $programme))->assertOk()->getContent();

    expect($texte)->not->toContain('import_key')->not->toContain('reference_import')->not->toContain('glsi-l');
});

it('exposes the verified assessment rules of a configuration', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    app(RegleEvaluationService::class)->definir($configuration, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    $reponse = $this->getJson(route('api.programmes.show', $configuration->unite->programme_id))
        ->assertOk()
        ->assertJsonPath('data.unites.0.matieres.0.evaluation_statut', 'verifie')
        ->assertJsonCount(2, 'data.unites.0.matieres.0.regles_evaluation')
        ->assertJsonPath('data.unites.0.matieres.0.regles_evaluation.0.composante', 'CONTROLE_CONTINU')
        ->assertJsonPath('data.unites.0.matieres.0.regles_evaluation.1.composante', 'EXAMEN_FINAL');

    // Poids comparés numériquement : 30 et 30.0 sont le même nombre JSON.
    expect($reponse->json('data.unites.0.matieres.0.regles_evaluation.0.poids'))->toEqual(30.0)
        ->and($reponse->json('data.unites.0.matieres.0.regles_evaluation.1.poids'))->toEqual(70.0);
});

it('returns 404 for an unknown program', function (): void {
    $this->getJson('/api/programmes/999999')->assertNotFound();
});

it('refuses guests, students and teachers on every program endpoint', function (): void {
    $programme = Programme::factory()->create();
    $configuration = ProgrammeMatiere::factory()->create();
    $appels = [
        ['getJson', '/api/programmes'],
        ['getJson', "/api/programmes/{$programme->id}"],
        ['getJson', '/api/programmes/999999'],
        ['getJson', "/api/programme-matieres/{$configuration->id}/affectations"],
    ];

    app('auth')->forgetGuards();
    foreach ($appels as [$methode, $url]) {
        $this->{$methode}($url)->assertUnauthorized();
    }

    foreach ([User::factory()->etudiant()->create(), User::factory()->enseignant()->create()] as $utilisateur) {
        $this->actingAs($utilisateur);

        foreach ($appels as [$methode, $url]) {
            $this->{$methode}($url)->assertForbidden();
        }
    }
});

it('does not allow any write on programs through the API', function (): void {
    $programme = Programme::factory()->create();

    $this->postJson('/api/programmes', ['niveau' => 'L1'])->assertStatus(405);
    $this->putJson("/api/programmes/{$programme->id}", ['niveau' => 'L2'])->assertStatus(405);
    $this->deleteJson("/api/programmes/{$programme->id}")->assertStatus(405);
});

it('keeps the legacy subject endpoints compatible with subjects that have no historical coefficient or teacher', function (): void {
    $officielle = Matiere::factory()->sansDonneesHistoriques()->create(['intitule' => 'Algèbre I']);
    $legacy = Matiere::factory()->create();

    $this->getJson(route('api.matieres.index', ['per_page' => 50]))
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'intitule', 'coefficient', 'enseignant_id', 'enseignant', 'notes_count', 'created_at', 'updated_at']]]);

    $this->getJson(route('api.matieres.show', $officielle))
        ->assertOk()
        ->assertJsonPath('data.coefficient', null)
        ->assertJsonPath('data.enseignant_id', null)
        ->assertJsonPath('data.enseignant', null);

    $this->getJson(route('api.matieres.show', $legacy))->assertOk()->assertJsonPath('data.enseignant.id', $legacy->enseignant_id);
});

it('still requires a coefficient and a teacher when creating a subject through the legacy API', function (): void {
    $this->postJson(route('api.matieres.store'), ['intitule' => 'Sans coefficient'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['coefficient', 'enseignant_id']);
});

it('refuses to delete a subject used by a program configuration with 409', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    $this->deleteJson(route('api.matieres.destroy', $configuration->matiere))->assertStatus(409);

    expect(Matiere::query()->whereKey($configuration->matiere_id)->exists())->toBeTrue();
});
