<?php

use App\Enums\StatutEvaluation;
use App\Exceptions\ConflitAcademiqueException;
use App\Models\ComposanteEvaluation;
use App\Models\Note;
use App\Models\ProgrammeMatiere;
use App\Services\RegleEvaluationService;
use Illuminate\Validation\ValidationException;

function serviceReglesAcad(): RegleEvaluationService
{
    return app(RegleEvaluationService::class);
}

function posterPoidsAcad(ProgrammeMatiere $configuration): array
{
    return $configuration->fresh()->regles()->with('composante')->get()
        ->mapWithKeys(fn ($regle): array => [$regle->composante->code => $regle->poids])->all();
}

it('stores a verified 30/70 configuration', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    serviceReglesAcad()->definir($configuration, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    expect(posterPoidsAcad($configuration))->toBe(['CONTROLE_CONTINU' => '30.00', 'EXAMEN_FINAL' => '70.00'])
        ->and($configuration->fresh()->evaluation_statut)->toBe(StatutEvaluation::Verifie)
        ->and(serviceReglesAcad()->estCalculable($configuration->fresh()))->toBeTrue();
});

it('supports a single 100% component', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    serviceReglesAcad()->definir($configuration, ['EXAMEN_FINAL' => '100']);

    expect(posterPoidsAcad($configuration))->toBe(['EXAMEN_FINAL' => '100.00'])
        ->and(serviceReglesAcad()->estCalculable($configuration->fresh()))->toBeTrue();
});

it('supports three components and future component types without schema change', function (): void {
    ComposanteEvaluation::query()->create(['code' => 'PROJET', 'libelle' => 'Projet', 'actif' => true]);
    $configuration = ProgrammeMatiere::factory()->create();

    serviceReglesAcad()->definir($configuration, ['CONTROLE_CONTINU' => 40, 'EXAMEN_FINAL' => 40, 'PROJET' => '20']);

    expect(posterPoidsAcad($configuration))->toBe(['CONTROLE_CONTINU' => '40.00', 'EXAMEN_FINAL' => '40.00', 'PROJET' => '20.00'])
        ->and(serviceReglesAcad()->estCalculable($configuration->fresh()))->toBeTrue();
});

it('supports decimal weights that total exactly 100', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    serviceReglesAcad()->definir($configuration, ['CONTROLE_CONTINU' => '33.33', 'EXAMEN_FINAL' => '66.67']);

    expect(serviceReglesAcad()->estCalculable($configuration->fresh()))->toBeTrue();
});

it('rejects a verified configuration that does not total 100', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    foreach ([['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 60], ['CONTROLE_CONTINU' => 30], ['CONTROLE_CONTINU' => 50, 'EXAMEN_FINAL' => 70]] as $poids) {
        expect(fn () => serviceReglesAcad()->definir($configuration, $poids))->toThrow(ValidationException::class);
    }

    expect($configuration->fresh()->regles)->toHaveCount(0);
});

it('rejects zero, negative, over-100 or over-precise weights and unknown components', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    foreach ([['EXAMEN_FINAL' => 0], ['EXAMEN_FINAL' => -10], ['EXAMEN_FINAL' => 100.01], ['EXAMEN_FINAL' => '70.123'], ['EXAMEN_FINAL' => 'abc'], ['INCONNUE' => 100], []] as $poids) {
        expect(fn () => serviceReglesAcad()->definir($configuration, $poids))->toThrow(ValidationException::class);
    }

    expect($configuration->fresh()->regles)->toHaveCount(0);
});

it('rejects an inactive component', function (): void {
    ComposanteEvaluation::query()->where('code', 'EXAMEN_FINAL')->update(['actif' => false]);
    $configuration = ProgrammeMatiere::factory()->create();

    expect(fn () => serviceReglesAcad()->definir($configuration, ['EXAMEN_FINAL' => 100]))->toThrow(ValidationException::class);
});

it('stores incomplete or unconfirmed configurations but never treats them as calculable', function (): void {
    $incomplete = ProgrammeMatiere::factory()->create();
    serviceReglesAcad()->definir($incomplete, ['CONTROLE_CONTINU' => 40], StatutEvaluation::Incomplet);

    $nonConfirmee = ProgrammeMatiere::factory()->create();
    serviceReglesAcad()->definir($nonConfirmee, ['CONTROLE_CONTINU' => 20, 'EXAMEN_FINAL' => 80], StatutEvaluation::NonConfirme);

    expect(serviceReglesAcad()->estCalculable($incomplete->fresh()))->toBeFalse()
        ->and(serviceReglesAcad()->estCalculable($nonConfirmee->fresh()))->toBeFalse()
        ->and($incomplete->fresh()->evaluation_statut)->toBe(StatutEvaluation::Incomplet)
        ->and(posterPoidsAcad($nonConfirmee))->toBe(['CONTROLE_CONTINU' => '20.00', 'EXAMEN_FINAL' => '80.00']);
});

it('still refuses a total above 100 for an incomplete configuration', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    expect(fn () => serviceReglesAcad()->definir($configuration, ['CONTROLE_CONTINU' => 60, 'EXAMEN_FINAL' => 60], StatutEvaluation::Incomplet))
        ->toThrow(ValidationException::class);
});

it('treats a configuration without rules as not calculable', function (): void {
    $configuration = ProgrammeMatiere::factory()->create(['evaluation_statut' => StatutEvaluation::Verifie]);

    expect(serviceReglesAcad()->estCalculable($configuration))->toBeFalse();
});

it('re-checks the total when rules were altered outside the service', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    serviceReglesAcad()->definir($configuration, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    $configuration->regles()->first()->update(['poids' => '10']);

    expect(serviceReglesAcad()->estCalculable($configuration->fresh()))->toBeFalse();
});

it('replaces the previous rules atomically and keeps them on a failed replacement', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    serviceReglesAcad()->definir($configuration, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    expect(fn () => serviceReglesAcad()->definir($configuration, ['EXAMEN_FINAL' => 90]))->toThrow(ValidationException::class);
    expect(posterPoidsAcad($configuration))->toBe(['CONTROLE_CONTINU' => '30.00', 'EXAMEN_FINAL' => '70.00']);

    serviceReglesAcad()->definir($configuration, ['EXAMEN_FINAL' => 100]);
    expect(posterPoidsAcad($configuration))->toBe(['EXAMEN_FINAL' => '100.00']);
});

it('locks the assessment configuration once grades reference it', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    serviceReglesAcad()->definir($configuration, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);
    Note::factory()->pourProgrammeMatiere($configuration)->create();

    expect(fn () => serviceReglesAcad()->definir($configuration, ['EXAMEN_FINAL' => 100]))->toThrow(ConflitAcademiqueException::class);
    expect(posterPoidsAcad($configuration))->toBe(['CONTROLE_CONTINU' => '30.00', 'EXAMEN_FINAL' => '70.00']);
});
