<?php

use App\Services\MoyenneService;

/*
 * Tests purs (sans base de données) de la logique de calcul : la configuration est
 * passée explicitement afin de ne dépendre ni du conteneur Laravel ni de config/.
 */

function serviceDeTest(): MoyenneService
{
    return new MoyenneService([
        'decimales' => 2,
        'admission' => ['seuil' => 10],
        'mentions' => [
            ['seuil' => 14, 'libelle' => 'Bien'],
            ['seuil' => 10, 'libelle' => 'Passable'],
            ['seuil' => 16, 'libelle' => 'Très bien'],
            ['seuil' => 12, 'libelle' => 'Assez bien'],
        ],
    ]);
}

it('computes the arithmetic mean of all grades of a subject, whatever their type', function (): void {
    expect(serviceDeTest()->moyenneMatiere(['10.00', '14.00', '12.00']))->toBe(12.0)
        ->and(serviceDeTest()->moyenneMatiere([15]))->toBe(15.0);
});

it('returns null for a subject without grades', function (): void {
    expect(serviceDeTest()->moyenneMatiere([]))->toBeNull();
});

it('handles zero and maximum grades', function (): void {
    $service = serviceDeTest();

    expect($service->moyenneMatiere(['0.00', '0.00']))->toBe(0.0)
        ->and($service->moyenneMatiere(['20.00', '20.00']))->toBe(20.0)
        ->and($service->moyenneGenerale([['coefficient' => '2.00', 'valeurs' => ['0.00']]]))->toBe(0.0)
        ->and($service->moyenneGenerale([['coefficient' => '2.00', 'valeurs' => ['20.00']]]))->toBe(20.0);
});

it('weights subject averages by their coefficient', function (): void {
    // Maths : (10 + 14) / 2 = 12, coef 3 ; Anglais : 8, coef 1 -> (12*3 + 8*1) / 4 = 11
    $moyenne = serviceDeTest()->moyenneGenerale([
        ['coefficient' => '3.00', 'valeurs' => ['10.00', '14.00']],
        ['coefficient' => '1.00', 'valeurs' => ['8.00']],
    ]);

    expect($moyenne)->toBe(11.0);
});

it('supports decimal coefficients and rounds the general average to two decimals', function (): void {
    // (13 * 2.5 + 9 * 1.5) / 4 = 11.5 ; puis (10 * 1 + 11 * 2) / 3 = 10.666... -> 10.67
    $service = serviceDeTest();

    expect($service->moyenneGenerale([
        ['coefficient' => '2.50', 'valeurs' => ['13.00']],
        ['coefficient' => '1.50', 'valeurs' => ['9.00']],
    ]))->toBe(11.5)
        ->and($service->moyenneGenerale([
            ['coefficient' => '1.00', 'valeurs' => ['10.00']],
            ['coefficient' => '2.00', 'valeurs' => ['11.00']],
        ]))->toBe(10.67);
});

it('ignores subjects without grades in the weighting', function (): void {
    $moyenne = serviceDeTest()->moyenneGenerale([
        ['coefficient' => '2.00', 'valeurs' => ['16.00']],
        ['coefficient' => '5.00', 'valeurs' => []],
    ]);

    expect($moyenne)->toBe(16.0);
});

it('returns an empty result when no grade exists at all', function (): void {
    $resultat = serviceDeTest()->calculer([['coefficient' => '2.00', 'valeurs' => []]]);

    expect($resultat->aUneMoyenne())->toBeFalse()
        ->and($resultat->toArray())->toBe(['moyenne' => null, 'mention' => null, 'statut' => null]);
});

it('assigns mention and statut with inclusive thresholds', function (float $moyenne, ?string $mention, string $statut): void {
    $service = serviceDeTest();

    expect($service->mention($moyenne))->toBe($mention)
        ->and($service->statut($moyenne))->toBe($statut);
})->with([
    'zéro' => [0.0, null, 'Ajourné'],
    'juste sous 10' => [9.99, null, 'Ajourné'],
    'seuil 10' => [10.0, 'Passable', 'Admis'],
    'juste sous 12' => [11.99, 'Passable', 'Admis'],
    'seuil 12' => [12.0, 'Assez bien', 'Admis'],
    'juste sous 14' => [13.99, 'Assez bien', 'Admis'],
    'seuil 14' => [14.0, 'Bien', 'Admis'],
    'juste sous 16' => [15.99, 'Bien', 'Admis'],
    'seuil 16' => [16.0, 'Très bien', 'Admis'],
    'maximum' => [20.0, 'Très bien', 'Admis'],
]);

it('evaluates thresholds on the average rounded to the published precision', function (): void {
    // 9.996 est publié « 10.00 » : il doit donc être traité comme 10.00 (décision documentée).
    expect(serviceDeTest()->statut(9.996))->toBe('Admis')
        ->and(serviceDeTest()->mention(9.996))->toBe('Passable')
        ->and(serviceDeTest()->statut(9.994))->toBe('Ajourné');
});

it('builds a full result from subjects', function (): void {
    $resultat = serviceDeTest()->calculer([
        ['coefficient' => '2.00', 'valeurs' => ['15.00', '17.00']],
        ['coefficient' => '1.00', 'valeurs' => ['16.00']],
    ]);

    expect($resultat->moyenne)->toBe(16.0)
        ->and($resultat->mention)->toBe('Très bien')
        ->and($resultat->statut)->toBe('Admis');
});
