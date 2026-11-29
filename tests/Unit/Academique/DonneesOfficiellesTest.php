<?php

use App\Enums\AnomalieAcademique;

/**
 * Contrôle du fichier de données extrait des fiches matières, sans base de données.
 *
 * @return array<string, mixed>
 */
function donneesOfficiellesAcademiques(): array
{
    $chemin = __DIR__.'/../../../database/data/academic/glsi_fiches_matieres.json';

    return json_decode((string) file_get_contents($chemin), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * @return list<array<string, mixed>>
 */
function unitesOfficielles(): array
{
    return array_merge(...array_map(fn (array $programme): array => $programme['unites'], donneesOfficiellesAcademiques()['programmes']));
}

/**
 * @return array<string, array<string, mixed>> ECUE indexés par « UE/ordre »
 */
function ecuesOfficiels(): array
{
    $ecues = [];

    foreach (unitesOfficielles() as $unite) {
        foreach ($unite['ecues'] as $ecue) {
            $ecues["{$unite['code']}/{$ecue['ordre']}"] = $ecue + ['_ue' => $unite['code']];
        }
    }

    return $ecues;
}

it('contains the 28 UE and 57 ECUE of the three documents', function (): void {
    expect(donneesOfficiellesAcademiques()['programmes'])->toHaveCount(3)
        ->and(unitesOfficielles())->toHaveCount(28)
        ->and(ecuesOfficiels())->toHaveCount(57);
});

it('does not invent an academic year, a specialty or semester 6', function (): void {
    $donnees = donneesOfficiellesAcademiques();

    expect(json_encode($donnees))->not->toContain('annee_universitaire')
        ->and(array_unique(array_column(unitesOfficielles(), 'semestre')))->not->toContain(6)
        ->and(max(array_column(unitesOfficielles(), 'semestre')))->toBe(5);

    foreach ($donnees['programmes'] as $programme) {
        expect($programme)->not->toHaveKey('specialite')->not->toHaveKey('specialite_id');
    }
});

it('keeps UE codes unique and ECUE codes as non-unique attributes', function (): void {
    $codes = array_column(unitesOfficielles(), 'code');
    expect($codes)->toHaveCount(count(array_unique($codes)));

    $codesEcue = [];
    foreach (ecuesOfficiels() as $ecue) {
        foreach (array_filter([$ecue['code_ecue'], $ecue['code_ecue_annexe']]) as $code) {
            $codesEcue[$code][] = $ecue['_ue'];
        }
    }

    expect(count($codesEcue['ECUEF511']))->toBeGreaterThan(1)
        ->and(count($codesEcue['ECUEF411']))->toBeGreaterThan(1);
});

it('flags the contradictory UE coefficients instead of correcting them', function (): void {
    $unites = array_column(unitesOfficielles(), null, 'code');

    expect($unites['UEF330']['coefficient'])->toBe('3')
        ->and($unites['UEF330']['anomalies'])->toContain('COEFFICIENT_UE_CONTRADICTOIRE')
        ->and($unites['UEF330']['statut_donnees'])->toBe('a_confirmer')
        ->and($unites['UEF530']['coefficient'])->toBe('1')
        ->and($unites['UEF530']['anomalies'])->toContain('COEFFICIENT_UE_CONTRADICTOIRE');
});

it('keeps missing coefficients and unreadable hours as null', function (): void {
    $unites = array_column(unitesOfficielles(), null, 'code');
    $ecues = ecuesOfficiels();

    foreach (['UEF310', 'UEO140', 'UEO410', 'UEO510'] as $code) {
        expect($unites[$code]['coefficient'])->toBeNull();
    }

    expect($ecues['UEF310/1']['coefficient'])->toBeNull()
        ->and($ecues['UEF410/2']['heures_td'])->toBeNull()
        ->and($ecues['UEF410/2']['heures_tp'])->toBeNull()
        ->and($ecues['UEF410/2']['anomalies'])->toContain('HEURES_TD_TP_ILLISIBLES');
});

it('only marks an evaluation as verified when its weights total exactly 100', function (): void {
    foreach (ecuesOfficiels() as $ecue) {
        $total = array_sum(array_map(fn (array $ligne): float => (float) $ligne['poids'], $ecue['evaluation']));

        if ($ecue['evaluation_statut'] === 'verifie') {
            expect($total)->toBe(100.0);
        } else {
            expect($ecue['evaluation_statut'])->toBeIn(['incomplet', 'non_confirme', 'absent']);
        }
    }
});

it('does not import weights that are missing or ambiguous in the documents', function (): void {
    $ecues = ecuesOfficiels();

    expect($ecues['UET110/1']['evaluation_statut'])->toBe('incomplet')->and($ecues['UET110/1']['evaluation'])->toBe([])
        ->and($ecues['UET210/1']['evaluation_statut'])->toBe('absent')->and($ecues['UET210/1']['evaluation'])->toBe([])
        ->and($ecues['UEO140/1']['evaluation_statut'])->toBe('absent')
        ->and($ecues['UET410/1']['evaluation_statut'])->toBe('non_confirme')
        ->and($ecues['UEF110/1']['evaluation'])->toBe([
            ['composante' => 'CONTROLE_CONTINU', 'poids' => '30.00'],
            ['composante' => 'EXAMEN_FINAL', 'poids' => '70.00'],
        ]);
});

it('only uses known anomaly codes', function (): void {
    $connus = array_map(fn (AnomalieAcademique $anomalie): string => $anomalie->value, AnomalieAcademique::cases());

    foreach (unitesOfficielles() as $unite) {
        expect($unite['anomalies'])->each->toBeIn($connus);

        foreach ($unite['ecues'] as $ecue) {
            expect($ecue['anomalies'])->each->toBeIn($connus);
        }
    }
});

it('marks a record as to be confirmed only when an academic value is doubtful', function (): void {
    foreach (ecuesOfficiels() as $ecue) {
        $douteux = $ecue['evaluation_statut'] !== 'verifie'
            || collect($ecue['anomalies'])->contains(fn (string $code): bool => AnomalieAcademique::from($code)->affecteLesValeursAcademiques());

        expect($ecue['statut_donnees'])->toBe($douteux ? 'a_confirmer' : 'verifie');
    }

    foreach (unitesOfficielles() as $unite) {
        $douteux = collect($unite['anomalies'])->contains(fn (string $code): bool => AnomalieAcademique::from($code)->affecteLesValeursAcademiques())
            || collect($unite['ecues'])->contains(fn (array $ecue): bool => $ecue['statut_donnees'] !== 'verifie');

        expect($unite['statut_donnees'])->toBe($douteux ? 'a_confirmer' : 'verifie');
    }
});
