<?php

use App\Enums\AnomalieAcademique;
use App\Enums\Niveau;
use App\Enums\Role;
use App\Enums\StatutDonnees;
use App\Enums\StatutEvaluation;
use App\Enums\StatutProgramme;
use App\Models\CorrectionDonnees;
use App\Models\JournalAudit;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\DetectionAnomaliesService;
use App\Services\Import\ImportProgrammeOfficielService;
use App\Services\RoleService;
use App\Support\AnomalieDetectee;

function detecteur(): DetectionAnomaliesService
{
    return app(DetectionAnomaliesService::class);
}

/**
 * @return array<string, AnomalieDetectee>
 */
function detParCle(Programme $programme): array
{
    $resultat = [];

    foreach (detecteur()->pourProgramme($programme) as $anomalie) {
        $resultat[$anomalie->cle()] = $anomalie;
    }

    return $resultat;
}

function detProgramme(): Programme
{
    return Programme::factory()->brouillon()->create(['niveau' => Niveau::L1]);
}

it('finds nothing on clean records', function (): void {
    $programme = detProgramme();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'coefficient' => 2]);
    ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id, 'code_ecue' => 'A1', 'code_ecue_annexe' => 'a1']);
    ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id, 'code_ecue' => 'A2']);

    expect(detecteur()->pourProgramme($programme))->toBe([]);
});

it('detects objective anomalies on stored values', function (): void {
    $programme = detProgramme();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'code' => 'UE1', 'coefficient' => null]);
    $sansCoef = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id, 'coefficient' => null, 'code_ecue' => 'X1']);
    $annexe = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id, 'code_ecue' => 'ECUET511', 'code_ecue_annexe' => 'ECUEF511']);
    $doublon = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id, 'code_ecue' => 'x1']);

    $anomalies = detParCle($programme);

    expect(array_keys($anomalies))->toEqualCanonicalizing([
        "unite:{$unite->id}:COEFFICIENT_UE_ABSENT",
        "ecue:{$sansCoef->id}:COEFFICIENT_ECUE_ABSENT",
        "ecue:{$sansCoef->id}:CODE_ECUE_DUPLIQUE",
        "ecue:{$doublon->id}:CODE_ECUE_DUPLIQUE",
        "ecue:{$annexe->id}:CODE_ANNEXE_DIFFERENT",
    ]);

    $coef = $anomalies["ecue:{$sansCoef->id}:COEFFICIENT_ECUE_ABSENT"];
    expect($coef->origine)->toBe('detection')
        ->and($coef->etat)->toBe('ouverte')
        ->and($coef->code->gravite())->toBe('elevee')
        ->and($coef->code->nature())->toBe('correction')
        ->and($coef->champsProposables())->toBe(['coefficient'])
        ->and($anomalies["ecue:{$annexe->id}:CODE_ANNEXE_DIFFERENT"]->preuves[0])->toContain('ECUEF511')
        ->and($anomalies["ecue:{$annexe->id}:CODE_ANNEXE_DIFFERENT"]->code->gravite())->toBe('faible');
});

it('merges import codes with detections and keeps provenance as evidence', function (): void {
    $programme = detProgramme();
    $unite = UniteEnseignement::factory()->create([
        'programme_id' => $programme->id, 'coefficient' => null, 'statut_donnees' => StatutDonnees::AConfirmer,
        'anomalies' => ['COEFFICIENT_UE_ABSENT', 'TOTAL_HEURES_INCOHERENT'],
        'source_document' => 'fiche-l1.pdf', 'source_section' => 'Fiche UE §3.1',
    ]);

    $anomalies = detParCle($programme);
    $coef = $anomalies["unite:{$unite->id}:COEFFICIENT_UE_ABSENT"];

    expect($anomalies)->toHaveCount(2)
        ->and($coef->origine)->toBe('import_et_detection')
        ->and($coef->preuves)->toHaveCount(2)
        ->and($coef->preuves[0])->toContain('fiche-l1.pdf')
        ->and($anomalies["unite:{$unite->id}:TOTAL_HEURES_INCOHERENT"]->origine)->toBe('import');
});

it('classifies decisions, information and unconfirmed values without inventing a rule', function (): void {
    $programme = detProgramme();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'anomalies' => ['UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE']]);
    $ponderee = ProgrammeMatiere::factory()->create([
        'unite_enseignement_id' => $unite->id, 'anomalies' => ['PONDERATIONS_ABSENTES', 'INTITULE_ANNEXE_DIFFERENT'],
        'evaluation_statut' => StatutEvaluation::Absent,
    ]);

    $anomalies = detParCle($programme);

    expect($anomalies["unite:{$unite->id}:UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE"]->etat)->toBe('decision')
        ->and($anomalies["ecue:{$ponderee->id}:PONDERATIONS_ABSENTES"]->etat)->toBe('decision')
        ->and($anomalies["ecue:{$ponderee->id}:PONDERATIONS_ABSENTES"]->champsProposables())->toBe([])
        ->and($anomalies["ecue:{$ponderee->id}:INTITULE_ANNEXE_DIFFERENT"]->etat)->toBe('information')
        ->and(AnomalieAcademique::IntituleAnnexeDifferent->nature())->toBe('signalement');

    $ponderee->update(['evaluation_statut' => StatutEvaluation::Verifie]);

    expect(detParCle($programme)["ecue:{$ponderee->id}:PONDERATIONS_ABSENTES"]->etat)->toBe('resolue');
});

it('is deterministic and never writes anything', function (): void {
    (new ImportProgrammeOfficielService)->importer();
    $programme = Programme::query()->firstOrFail();
    $journal = JournalAudit::query()->count();

    $premiere = array_map(fn (AnomalieDetectee $a): string => $a->cle().'|'.$a->etat, detecteur()->pourProgramme($programme));
    $seconde = array_map(fn (AnomalieDetectee $a): string => $a->cle().'|'.$a->etat, detecteur()->pourProgramme($programme));

    expect($premiere)->not->toBeEmpty()
        ->and($seconde)->toBe($premiere)
        ->and(count(array_unique($premiere)))->toBe(count($premiere))
        ->and(CorrectionDonnees::query()->count())->toBe(0)
        ->and(JournalAudit::query()->count())->toBe($journal);
});

it('lists every import code of the official files', function (): void {
    (new ImportProgrammeOfficielService)->importer();
    $admin = User::factory()->admin()->create();

    $codes = array_unique(array_map(fn (AnomalieDetectee $a): string => $a->code->value, detecteur()->pourLecteur($admin)));

    expect(count($codes))->toBe(count(AnomalieAcademique::cases()));
});

it('limits a coordinator to assigned programmes', function (): void {
    $mien = detProgramme();
    $autre = detProgramme();
    UniteEnseignement::factory()->create(['programme_id' => $mien->id, 'coefficient' => null]);
    UniteEnseignement::factory()->create(['programme_id' => $autre->id, 'coefficient' => null]);
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    app(RoleService::class)->coordonner($coordinateur, $mien);

    $programmes = array_unique(array_map(fn (AnomalieDetectee $a): int => $a->programme->id, detecteur()->pourLecteur($coordinateur)));

    expect($programmes)->toBe([$mien->id])
        ->and(detecteur()->pourLecteur(User::factory()->avecRoles(Role::SuperAdmin)->create()))->toBe([]);
});

it('is computed the same way for programmes in every lifecycle state', function (): void {
    $programme = Programme::factory()->create(['statut' => StatutProgramme::Valide]);
    UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'coefficient' => null]);

    expect(detecteur()->pourProgramme($programme))->toHaveCount(1);
});
