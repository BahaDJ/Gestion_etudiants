<?php

use App\Enums\StatutEvaluation;
use App\Models\ProgrammeMatiere;
use App\Services\MoyenneEcueService;
use App\Services\RegleEvaluationService;

function configurationCalculAcad(array $poids, StatutEvaluation $statut = StatutEvaluation::Verifie): ProgrammeMatiere
{
    $configuration = ProgrammeMatiere::factory()->create();

    return app(RegleEvaluationService::class)->definir($configuration, $poids, $statut);
}

function calculerAcad(ProgrammeMatiere $configuration, array $notes): array
{
    return app(MoyenneEcueService::class)->calculer($configuration, $notes)->toArray();
}

it('computes a 30/70 average', function (): void {
    $configuration = configurationCalculAcad(['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    expect(calculerAcad($configuration, ['CONTROLE_CONTINU' => '10', 'EXAMEN_FINAL' => '14']))
        ->toBe(['disponible' => true, 'moyenne' => '12.800000', 'raison' => null]);
});

it('computes a 20/80 average', function (): void {
    $configuration = configurationCalculAcad(['CONTROLE_CONTINU' => 20, 'EXAMEN_FINAL' => 80]);

    expect(calculerAcad($configuration, ['CONTROLE_CONTINU' => 15, 'EXAMEN_FINAL' => 10])['moyenne'])->toBe('11.000000');
});

it('returns the grade itself for a single 100% component', function (): void {
    $configuration = configurationCalculAcad(['EXAMEN_FINAL' => 100]);

    expect(calculerAcad($configuration, ['EXAMEN_FINAL' => '13.25'])['moyenne'])->toBe('13.250000');
});

it('handles the boundary grades 0 and 20', function (): void {
    $configuration = configurationCalculAcad(['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    expect(calculerAcad($configuration, ['CONTROLE_CONTINU' => 0, 'EXAMEN_FINAL' => 0])['moyenne'])->toBe('0.000000')
        ->and(calculerAcad($configuration, ['CONTROLE_CONTINU' => 20, 'EXAMEN_FINAL' => 20])['moyenne'])->toBe('20.000000')
        ->and(calculerAcad($configuration, ['CONTROLE_CONTINU' => '20.00', 'EXAMEN_FINAL' => '0'])['moyenne'])->toBe('6.000000');
});

it('does not round prematurely and stays exact with decimal weights', function (): void {
    $configuration = configurationCalculAcad(['CONTROLE_CONTINU' => '33.33', 'EXAMEN_FINAL' => '66.67']);

    // 33,33 % × 10,01 + 66,67 % × 12,34 = 11,563411 exactement (aucun arrondi intermédiaire).
    expect(calculerAcad($configuration, ['CONTROLE_CONTINU' => '10.01', 'EXAMEN_FINAL' => '12.34'])['moyenne'])->toBe('11.563411')
        ->and(calculerAcad($configuration, ['CONTROLE_CONTINU' => '10', 'EXAMEN_FINAL' => '10'])['moyenne'])->toBe('10.000000');
});

it('accepts grades given as floats or with a decimal comma', function (): void {
    $configuration = configurationCalculAcad(['CONTROLE_CONTINU' => 50, 'EXAMEN_FINAL' => 50]);

    expect(calculerAcad($configuration, ['CONTROLE_CONTINU' => 12.5, 'EXAMEN_FINAL' => '8,5'])['moyenne'])->toBe('10.500000');
});

it('makes the average unavailable, not zero, when a grade is missing', function (): void {
    $configuration = configurationCalculAcad(['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    foreach ([['CONTROLE_CONTINU' => 12], ['EXAMEN_FINAL' => 12], ['CONTROLE_CONTINU' => null, 'EXAMEN_FINAL' => 12], ['CONTROLE_CONTINU' => '', 'EXAMEN_FINAL' => 12], []] as $notes) {
        $resultat = calculerAcad($configuration, $notes);

        expect($resultat['disponible'])->toBeFalse()->and($resultat['moyenne'])->toBeNull()->and($resultat['raison'])->toBeString();
    }
});

it('rejects out-of-range or malformed grades', function (): void {
    $configuration = configurationCalculAcad(['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    foreach (['20.01', '-1', 'abc', '10.555', 21] as $invalide) {
        $resultat = calculerAcad($configuration, ['CONTROLE_CONTINU' => $invalide, 'EXAMEN_FINAL' => 10]);

        expect($resultat['disponible'])->toBeFalse()->and($resultat['moyenne'])->toBeNull();
    }
});

it('never computes from an incomplete, unconfirmed or missing configuration', function (): void {
    $incomplete = configurationCalculAcad(['CONTROLE_CONTINU' => 40], StatutEvaluation::Incomplet);
    $nonConfirmee = configurationCalculAcad(['CONTROLE_CONTINU' => 20, 'EXAMEN_FINAL' => 80], StatutEvaluation::NonConfirme);
    $absente = ProgrammeMatiere::factory()->create();

    foreach ([$incomplete, $nonConfirmee, $absente] as $configuration) {
        $resultat = calculerAcad($configuration, ['CONTROLE_CONTINU' => 10, 'EXAMEN_FINAL' => 10]);

        expect($resultat['disponible'])->toBeFalse()->and($resultat['moyenne'])->toBeNull();
    }
});

it('ignores grades of unknown components and never maps DS, EXAMEN or TP by itself', function (): void {
    $configuration = configurationCalculAcad(['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    expect(calculerAcad($configuration, ['DS' => 10, 'EXAMEN' => 10, 'TP' => 10])['disponible'])->toBeFalse()
        ->and(calculerAcad($configuration, ['CONTROLE_CONTINU' => 10, 'EXAMEN_FINAL' => 10, 'DS' => 0])['moyenne'])->toBe('10.000000');
});
