<?php

use App\Enums\StatutProgramme;
use App\Models\AnneeUniversitaire;
use App\Models\ComposanteEvaluation;
use App\Models\Inscription;
use App\Models\JournalAudit;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\ProgrammeService;
use App\Services\RegleEvaluationService;
use Illuminate\Validation\ValidationException;

function programmes(): ProgrammeService
{
    return app(ProgrammeService::class);
}

function programmeComplet(StatutProgramme $statut = StatutProgramme::Brouillon): Programme
{
    $programme = Programme::factory()->create(['statut' => $statut]);
    UniteEnseignement::factory()->create(['programme_id' => $programme->id]);

    return $programme;
}

it('follows the review workflow and journals every transition', function (): void {
    $this->actingAs($admin = User::factory()->admin()->create());
    $programme = programmeComplet();

    foreach ([StatutProgramme::EnRevue, StatutProgramme::Approuve, StatutProgramme::Valide, StatutProgramme::Archive] as $cible) {
        programmes()->changerStatut($programme, $cible);
    }

    $journal = JournalAudit::query()->where('cible_type', 'programmes')->where('cible_id', $programme->id)->orderBy('id')->get();

    expect($programme->refresh()->statut)->toBe(StatutProgramme::Archive)
        ->and($journal)->toHaveCount(4)
        ->and($journal->first()?->details)->toMatchArray(['de' => 'brouillon', 'vers' => 'en_revue'])
        ->and($journal->first()?->user_id)->toBe($admin->id);
});

it('refuses invalid transitions, a correction without reason and an incomplete approval', function (): void {
    $brouillon = programmeComplet();
    $enRevue = programmeComplet(StatutProgramme::EnRevue);
    $incomplet = Programme::factory()->create(['statut' => StatutProgramme::EnRevue]);

    expect(fn () => programmes()->changerStatut($brouillon, StatutProgramme::Valide))->toThrow(ValidationException::class)
        ->and(fn () => programmes()->changerStatut($brouillon, StatutProgramme::Archive))->toThrow(ValidationException::class)
        ->and(fn () => programmes()->changerStatut($enRevue, StatutProgramme::ACorriger))->toThrow(ValidationException::class)
        ->and(programmes()->changerStatut($enRevue, StatutProgramme::ACorriger, 'Crédits UEF330 à vérifier')->statut)->toBe(StatutProgramme::ACorriger)
        ->and(fn () => programmes()->changerStatut($incomplet, StatutProgramme::Approuve))->toThrow(ValidationException::class);
});

it('refuses to archive a programme with active registrations', function (): void {
    $programme = programmeComplet(StatutProgramme::Valide);
    Inscription::factory()->create(['programme_id' => $programme->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]);

    expect(fn () => programmes()->changerStatut($programme, StatutProgramme::Archive))->toThrow(ValidationException::class);
});

it('requires the review path for direct activation when configured', function (): void {
    config(['scolarite.programmes.revue_obligatoire' => true]);

    expect(fn () => programmes()->valider(programmeComplet()))->toThrow(ValidationException::class)
        ->and(programmes()->valider(programmeComplet(StatutProgramme::Approuve))->statut)->toBe(StatutProgramme::Valide)
        ->and(fn () => programmes()->valider(programmeComplet(StatutProgramme::Archive)))->toThrow(ValidationException::class);
});

it('freezes the structure while in review, approved or archived', function (): void {
    foreach ([StatutProgramme::EnRevue, StatutProgramme::Approuve, StatutProgramme::Archive] as $statut) {
        $programme = programmeComplet($statut);
        $configuration = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $programme->unites()->firstOrFail()->id]);

        expect(fn () => programmes()->ajouterUnite($programme, ['code' => 'UEX', 'intitule' => 'U', 'semestre' => 1]))->toThrow(ValidationException::class)
            ->and(fn () => programmes()->modifierMatiere($configuration, ['ordre' => 9]))->toThrow(ValidationException::class)
            ->and(fn () => app(RegleEvaluationService::class)->definir($configuration, ['CONTROLE_CONTINU' => 100]))->toThrow(ValidationException::class);
    }
});

it('duplicates a programme into a new year as an independent draft', function (): void {
    $source = programmeComplet(StatutProgramme::Valide);
    $configuration = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $source->unites()->firstOrFail()->id, 'coefficient' => 2.5]);
    app(RegleEvaluationService::class)->definir($configuration, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);
    $annee = AnneeUniversitaire::factory()->create();

    $copie = programmes()->dupliquer($source, ['annee_universitaire_id' => $annee->id]);
    $copieConfiguration = $copie->unites()->firstOrFail()->matieres()->with('regles')->firstOrFail();

    expect($copie->statut)->toBe(StatutProgramme::Brouillon)
        ->and($copie->programme_source_id)->toBe($source->id)
        ->and($copie->annee_universitaire_id)->toBe($annee->id)
        ->and($copie->specialite_id)->toBe($source->specialite_id)
        ->and($copieConfiguration->id)->not->toBe($configuration->id)
        ->and($copieConfiguration->coefficient)->toEqual('2.50')
        ->and($copieConfiguration->regles->pluck('poids', 'composante_evaluation_id')->all())->toEqual([
            ComposanteEvaluation::query()->where('code', 'CONTROLE_CONTINU')->value('id') => '30.00',
            ComposanteEvaluation::query()->where('code', 'EXAMEN_FINAL')->value('id') => '70.00',
        ])
        ->and($source->refresh()->statut)->toBe(StatutProgramme::Valide)
        ->and($source->unites()->count())->toBe(1);

    expect(fn () => programmes()->dupliquer($source, ['annee_universitaire_id' => $annee->id]))->toThrow(ValidationException::class);
});

it('exposes the lifecycle through the API to administrators only', function (): void {
    $programme = programmeComplet();
    $annee = AnneeUniversitaire::factory()->create();

    $this->actingAs(User::factory()->enseignant()->create());
    $this->postJson(route('api.programmes.statut', $programme), ['statut' => 'en_revue'])->assertForbidden();
    $this->postJson(route('api.programmes.dupliquer', $programme), ['annee_universitaire_id' => $annee->id])->assertForbidden();
    $this->getJson(route('api.programmes.journal', $programme))->assertForbidden();

    $this->actingAs(User::factory()->admin()->create(['name' => 'Responsable']));
    $this->postJson(route('api.programmes.statut', $programme), ['statut' => 'inconnu'])->assertUnprocessable()->assertJsonValidationErrors(['statut']);
    $this->postJson(route('api.programmes.statut', $programme), ['statut' => 'valide'])->assertUnprocessable()->assertJsonValidationErrors(['statut']);
    $this->postJson(route('api.programmes.statut', $programme), ['statut' => 'en_revue'])->assertOk()->assertJsonPath('data.statut', 'en_revue');
    $this->postJson(route('api.programmes.dupliquer', $programme), ['annee_universitaire_id' => $annee->id])->assertCreated()->assertJsonPath('data.statut', 'brouillon')->assertJsonPath('data.unites_count', 1);

    $this->getJson(route('api.programmes.journal', $programme))->assertOk()
        ->assertJsonPath('data.0.action', 'programme.statut')
        ->assertJsonPath('data.0.auteur', 'Responsable')
        ->assertJsonMissingPath('data.0.user_id');
});
