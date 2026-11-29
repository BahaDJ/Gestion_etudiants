<?php

use App\Enums\AnomalieAcademique;
use App\Enums\Niveau;

it('maps each level to its two semesters', function (): void {
    expect(Niveau::L1->semestres())->toBe([1, 2])
        ->and(Niveau::L2->semestres())->toBe([3, 4])
        ->and(Niveau::L3->semestres())->toBe([5, 6]);
});

it('checks semester compatibility', function (): void {
    expect(Niveau::L1->accepteSemestre(2))->toBeTrue()
        ->and(Niveau::L1->accepteSemestre(3))->toBeFalse()
        ->and(Niveau::L3->accepteSemestre(5))->toBeTrue()
        ->and(Niveau::L3->accepteSemestre(0))->toBeFalse()
        ->and(Niveau::L3->accepteSemestre(7))->toBeFalse();
});

it('only knows L1, L2 and L3', function (): void {
    expect(Niveau::values())->toBe(['L1', 'L2', 'L3'])
        ->and(Niveau::tryFrom('L4'))->toBeNull();
});

it('gives every anomaly a review category', function (): void {
    foreach (AnomalieAcademique::cases() as $anomalie) {
        expect($anomalie->categorie())->toBeString()->not->toBe('');
    }
});
