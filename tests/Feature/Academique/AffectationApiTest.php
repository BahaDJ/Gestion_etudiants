<?php

use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\ProgrammeMatiere;
use App\Models\User;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $this->configuration = ProgrammeMatiere::factory()->create();
});

function urlAffectationsAcad(ProgrammeMatiere $configuration): string
{
    return "/api/programme-matieres/{$configuration->id}/affectations";
}

it('creates an assignment', function (): void {
    $enseignant = Enseignant::factory()->create();

    $this->postJson(urlAffectationsAcad($this->configuration), ['enseignant_id' => $enseignant->id, 'date_debut' => '2100-09-01'])
        ->assertCreated()
        ->assertJsonPath('data.enseignant_id', $enseignant->id)
        ->assertJsonPath('data.programme_matiere_id', $this->configuration->id)
        ->assertJsonPath('data.date_debut', '2100-09-01')
        ->assertJsonPath('data.date_fin', null)
        ->assertJsonPath('data.en_cours', true)
        ->assertJsonStructure(['data' => ['id', 'enseignant' => ['id', 'nom', 'prenom', 'actif']]]);
});

it('rejects an overlapping assignment with 409', function (): void {
    AffectationEnseignant::factory()->create(['programme_matiere_id' => $this->configuration->id, 'date_debut' => '2100-09-01', 'date_fin' => null]);

    $this->postJson(urlAffectationsAcad($this->configuration), ['enseignant_id' => Enseignant::factory()->create()->id, 'date_debut' => '2100-10-01', 'date_fin' => '2100-12-31'])
        ->assertStatus(409);

    expect(AffectationEnseignant::query()->count())->toBe(1);
});

it('validates dates, teacher and protected fields', function (): void {
    $enseignant = Enseignant::factory()->create();
    $inactif = Enseignant::factory()->inactive()->create();

    $this->postJson(urlAffectationsAcad($this->configuration), [])->assertUnprocessable()->assertJsonValidationErrors(['enseignant_id', 'date_debut']);
    $this->postJson(urlAffectationsAcad($this->configuration), ['enseignant_id' => $enseignant->id, 'date_debut' => '01/09/2100'])->assertUnprocessable()->assertJsonValidationErrors(['date_debut']);
    $this->postJson(urlAffectationsAcad($this->configuration), ['enseignant_id' => $enseignant->id, 'date_debut' => '2100-09-02', 'date_fin' => '2100-09-01'])->assertUnprocessable()->assertJsonValidationErrors(['date_fin']);
    $this->postJson(urlAffectationsAcad($this->configuration), ['enseignant_id' => $inactif->id, 'date_debut' => '2100-09-01'])->assertUnprocessable()->assertJsonValidationErrors(['enseignant_id']);
    $this->postJson(urlAffectationsAcad($this->configuration), ['enseignant_id' => 999999, 'date_debut' => '2100-09-01'])->assertUnprocessable()->assertJsonValidationErrors(['enseignant_id']);
    $this->postJson(urlAffectationsAcad($this->configuration), ['enseignant_id' => $enseignant->id, 'date_debut' => '2100-09-01', 'programme_matiere_id' => 999, 'id' => 1])->assertUnprocessable()->assertJsonValidationErrors(['programme_matiere_id', 'id']);

    expect(AffectationEnseignant::query()->count())->toBe(0);
});

it('returns 404 for an assignment on an unknown configuration', function (): void {
    $this->postJson('/api/programme-matieres/999999/affectations', ['enseignant_id' => Enseignant::factory()->create()->id, 'date_debut' => '2100-09-01'])->assertNotFound();
    $this->getJson('/api/programme-matieres/999999/affectations')->assertNotFound();
});

it('replaces a teacher and exposes the whole history', function (): void {
    $ancien = Enseignant::factory()->create();
    $nouveau = Enseignant::factory()->create();
    $affectation = AffectationEnseignant::factory()->create(['programme_matiere_id' => $this->configuration->id, 'enseignant_id' => $ancien->id, 'date_debut' => '2100-09-01']);

    $this->postJson("/api/affectations/{$affectation->id}/remplacement", ['enseignant_id' => $nouveau->id, 'date_effet' => '2101-02-01'])
        ->assertCreated()
        ->assertJsonPath('data.enseignant_id', $nouveau->id)
        ->assertJsonPath('data.date_debut', '2101-02-01')
        ->assertJsonPath('data.date_fin', null);

    $this->getJson(urlAffectationsAcad($this->configuration))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.enseignant_id', $ancien->id)
        ->assertJsonPath('data.0.date_fin', '2101-01-31')
        ->assertJsonPath('data.0.en_cours', false)
        ->assertJsonPath('data.1.enseignant_id', $nouveau->id)
        ->assertJsonPath('data.1.en_cours', true);
});

it('rejects an invalid replacement', function (): void {
    $enseignant = Enseignant::factory()->create();
    $affectation = AffectationEnseignant::factory()->create(['programme_matiere_id' => $this->configuration->id, 'enseignant_id' => $enseignant->id, 'date_debut' => '2100-09-01']);

    $this->postJson("/api/affectations/{$affectation->id}/remplacement", ['enseignant_id' => $enseignant->id, 'date_effet' => '2101-02-01'])->assertUnprocessable()->assertJsonValidationErrors(['enseignant_id']);
    $this->postJson("/api/affectations/{$affectation->id}/remplacement", ['enseignant_id' => Enseignant::factory()->create()->id, 'date_effet' => '2100-09-01'])->assertUnprocessable()->assertJsonValidationErrors(['date_effet']);
    $this->postJson("/api/affectations/{$affectation->id}/remplacement", [])->assertUnprocessable();
    $this->postJson('/api/affectations/999999/remplacement', ['enseignant_id' => Enseignant::factory()->create()->id, 'date_effet' => '2101-02-01'])->assertNotFound();

    expect(AffectationEnseignant::query()->count())->toBe(1)->and($affectation->fresh()->date_fin)->toBeNull();
});

it('refuses guests, students and teachers on every assignment endpoint', function (): void {
    $affectation = AffectationEnseignant::factory()->create(['programme_matiere_id' => $this->configuration->id]);
    $enseignant = Enseignant::factory()->create();
    $appels = [
        ['getJson', urlAffectationsAcad($this->configuration), []],
        ['postJson', urlAffectationsAcad($this->configuration), ['enseignant_id' => $enseignant->id, 'date_debut' => '2150-01-01']],
        ['postJson', "/api/affectations/{$affectation->id}/remplacement", ['enseignant_id' => $enseignant->id, 'date_effet' => '2101-02-01']],
        ['postJson', '/api/affectations/999999/remplacement', ['enseignant_id' => $enseignant->id, 'date_effet' => '2101-02-01']],
    ];

    app('auth')->forgetGuards();
    foreach ($appels as [$methode, $url, $donnees]) {
        $this->{$methode}($url, $donnees)->assertUnauthorized();
    }

    foreach ([User::factory()->etudiant()->create(), User::factory()->enseignant()->create()] as $utilisateur) {
        $this->actingAs($utilisateur);

        foreach ($appels as [$methode, $url, $donnees]) {
            $this->{$methode}($url, $donnees)->assertForbidden();
        }
    }

    expect(AffectationEnseignant::query()->count())->toBe(1)->and($affectation->fresh()->date_fin)->toBeNull();
});
