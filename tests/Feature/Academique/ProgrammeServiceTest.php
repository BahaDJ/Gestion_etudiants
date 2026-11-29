<?php

use App\Enums\Niveau;
use App\Enums\StatutProgramme;
use App\Exceptions\ConflitAcademiqueException;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use App\Services\ProgrammeService;
use Illuminate\Validation\ValidationException;

function serviceProgrammeAcad(): ProgrammeService
{
    return app(ProgrammeService::class);
}

it('creates a program as a draft, never directly validated', function (): void {
    $programme = serviceProgrammeAcad()->creer([
        'niveau' => 'L2',
        'specialite_id' => Specialite::factory()->create()->id,
        'annee_universitaire_id' => AnneeUniversitaire::factory()->create()->id,
        'statut' => 'valide',
    ]);

    expect($programme->statut)->toBe(StatutProgramme::Brouillon)->and($programme->niveau)->toBe(Niveau::L2);
});

it('rejects an invalid level, an unknown or inactive specialty and an unknown year', function (): void {
    foreach ([
        ['niveau' => 'L4'],
        ['niveau' => ''],
        [],
        ['niveau' => 'L1', 'specialite_id' => 999999],
        ['niveau' => 'L1', 'specialite_id' => Specialite::factory()->create(['actif' => false])->id],
        ['niveau' => 'L1', 'annee_universitaire_id' => 999999],
    ] as $donnees) {
        expect(fn () => serviceProgrammeAcad()->creer($donnees))->toThrow(ValidationException::class);
    }

    expect(Programme::query()->count())->toBe(0);
});

it('refuses a duplicate program for the same specialty, year and level', function (): void {
    $specialite = Specialite::factory()->create();
    $annee = AnneeUniversitaire::factory()->create();
    $donnees = ['niveau' => 'L1', 'specialite_id' => $specialite->id, 'annee_universitaire_id' => $annee->id];

    serviceProgrammeAcad()->creer($donnees);

    expect(fn () => serviceProgrammeAcad()->creer($donnees))->toThrow(ValidationException::class);
    expect(Programme::query()->count())->toBe(1);
});

it('validates a program only with specialty, year and at least one UE', function (): void {
    $sansRattachement = Programme::factory()->brouillon()->create();
    UniteEnseignement::factory()->create(['programme_id' => $sansRattachement->id]);

    $sansUnite = Programme::factory()->create(['statut' => StatutProgramme::Brouillon]);

    $complet = Programme::factory()->create(['statut' => StatutProgramme::Brouillon]);
    UniteEnseignement::factory()->create(['programme_id' => $complet->id]);

    expect(fn () => serviceProgrammeAcad()->valider($sansRattachement))->toThrow(ValidationException::class)
        ->and(fn () => serviceProgrammeAcad()->valider($sansUnite))->toThrow(ValidationException::class)
        ->and(serviceProgrammeAcad()->valider($complet)->statut)->toBe(StatutProgramme::Valide)
        ->and($sansRattachement->fresh()->statut)->toBe(StatutProgramme::Brouillon);
});

it('adds a UE only on a semester compatible with the program level', function (): void {
    $l1 = Programme::factory()->niveau(Niveau::L1)->create();
    $l3 = Programme::factory()->niveau(Niveau::L3)->create();

    foreach ([1, 2] as $semestre) {
        serviceProgrammeAcad()->ajouterUnite($l1, ['code' => "UEF{$semestre}", 'intitule' => 'U', 'semestre' => $semestre]);
    }
    foreach ([5, 6] as $semestre) {
        serviceProgrammeAcad()->ajouterUnite($l3, ['code' => "UEF{$semestre}", 'intitule' => 'U', 'semestre' => $semestre]);
    }

    foreach ([3, 4, 5, 6] as $semestre) {
        expect(fn () => serviceProgrammeAcad()->ajouterUnite($l1, ['code' => "X{$semestre}", 'intitule' => 'U', 'semestre' => $semestre]))->toThrow(ValidationException::class);
    }
    foreach ([1, 4, 7, 0] as $semestre) {
        expect(fn () => serviceProgrammeAcad()->ajouterUnite($l3, ['code' => "Y{$semestre}", 'intitule' => 'U', 'semestre' => $semestre]))->toThrow(ValidationException::class);
    }

    expect($l1->unites()->count())->toBe(2)->and($l3->unites()->count())->toBe(2);
});

it('validates UE credits and coefficient', function (): void {
    $programme = Programme::factory()->create();
    $base = ['code' => 'UEF1', 'intitule' => 'U', 'semestre' => 1];

    foreach ([['credits' => -1], ['credits' => 'x'], ['coefficient' => 0], ['coefficient' => -2], ['coefficient' => 1.234], ['coefficient' => 100], ['code' => ''], ['intitule' => '']] as $invalide) {
        expect(fn () => serviceProgrammeAcad()->ajouterUnite($programme, $invalide + $base))->toThrow(ValidationException::class);
    }

    $unite = serviceProgrammeAcad()->ajouterUnite($programme, $base + ['credits' => null, 'coefficient' => null]);
    expect($unite->fresh()->credits)->toBeNull()->and($unite->fresh()->coefficient)->toBeNull();

    $decimale = serviceProgrammeAcad()->ajouterUnite($programme, ['code' => 'UEF2', 'intitule' => 'U', 'semestre' => 2, 'coefficient' => 3.5, 'credits' => 0]);
    expect($decimale->fresh()->coefficient)->toBe('3.50')->and($decimale->fresh()->credits)->toBe(0);
});

it('refuses a duplicate UE code inside one program but accepts it in another', function (): void {
    $programme = Programme::factory()->create();
    $autre = Programme::factory()->create();
    $donnees = ['code' => 'UEF110', 'intitule' => 'U', 'semestre' => 1];

    serviceProgrammeAcad()->ajouterUnite($programme, $donnees);
    serviceProgrammeAcad()->ajouterUnite($autre, $donnees);

    expect(fn () => serviceProgrammeAcad()->ajouterUnite($programme, $donnees))->toThrow(ValidationException::class);
});

it('adds a subject configuration with decimal hours and unknown values kept null', function (): void {
    $unite = UniteEnseignement::factory()->create();
    $matiere = Matiere::factory()->sansDonneesHistoriques()->create();

    $configuration = serviceProgrammeAcad()->ajouterMatiere($unite, $matiere, [
        'ordre' => 1, 'heures_cours' => 10.5, 'heures_td' => null, 'credits' => 3, 'coefficient' => 1.5,
        'evaluation_statut' => 'verifie', 'anomalies' => ['x'],
    ])->fresh();

    expect($configuration->heures_cours)->toBe('10.50')
        ->and($configuration->heures_td)->toBeNull()
        ->and($configuration->heures_tp)->toBeNull()
        ->and($configuration->coefficient)->toBe('1.50')
        ->and($configuration->evaluation_statut->value)->toBe('absent')
        ->and($configuration->anomalies)->toBeNull();
});

it('rejects invalid hours, credits, coefficients and duplicates in a configuration', function (): void {
    $unite = UniteEnseignement::factory()->create();
    $matiere = Matiere::factory()->sansDonneesHistoriques()->create();

    foreach ([['heures_cours' => -1], ['heures_tp' => 'x'], ['heures_td' => 1000], ['credits' => -3], ['coefficient' => 0], ['ordre' => 0]] as $invalide) {
        expect(fn () => serviceProgrammeAcad()->ajouterMatiere($unite, $matiere, $invalide + ['ordre' => 1]))->toThrow(ValidationException::class);
    }
    expect(fn () => serviceProgrammeAcad()->ajouterMatiere($unite, $matiere, []))->toThrow(ValidationException::class);

    serviceProgrammeAcad()->ajouterMatiere($unite, $matiere, ['ordre' => 1]);

    expect(fn () => serviceProgrammeAcad()->ajouterMatiere($unite, $matiere, ['ordre' => 2]))->toThrow(ValidationException::class);
    expect($unite->matieres()->count())->toBe(1);
});

it('lets the same subject carry different coefficients in different programs', function (): void {
    $matiere = Matiere::factory()->sansDonneesHistoriques()->create();

    $a = serviceProgrammeAcad()->ajouterMatiere(UniteEnseignement::factory()->create(), $matiere, ['ordre' => 1, 'coefficient' => 1.5]);
    $b = serviceProgrammeAcad()->ajouterMatiere(UniteEnseignement::factory()->create(), $matiere, ['ordre' => 1, 'coefficient' => 2]);

    expect($a->fresh()->coefficient)->toBe('1.50')->and($b->fresh()->coefficient)->toBe('2.00');
});

it('updates a configuration but freezes coefficient and credits once graded', function (): void {
    $configuration = ProgrammeMatiere::factory()->create(['coefficient' => 1.5, 'credits' => 3, 'heures_cours' => 21]);

    serviceProgrammeAcad()->modifierMatiere($configuration, ['coefficient' => 2, 'heures_cours' => 24]);
    expect($configuration->fresh()->coefficient)->toBe('2.00')->and($configuration->fresh()->heures_cours)->toBe('24.00');

    Note::factory()->pourProgrammeMatiere($configuration)->create();

    serviceProgrammeAcad()->modifierMatiere($configuration, ['heures_cours' => 28]);
    expect($configuration->fresh()->heures_cours)->toBe('28.00');

    expect(fn () => serviceProgrammeAcad()->modifierMatiere($configuration, ['coefficient' => 3]))->toThrow(ConflitAcademiqueException::class)
        ->and(fn () => serviceProgrammeAcad()->modifierMatiere($configuration, ['credits' => 6]))->toThrow(ConflitAcademiqueException::class);

    expect($configuration->fresh()->coefficient)->toBe('2.00')->and($configuration->fresh()->credits)->toBe(3);
});

it('attaches a class only to a validated program', function (): void {
    $classe = Classe::factory()->create();
    $brouillon = Programme::factory()->brouillon()->create();
    $archive = Programme::factory()->create(['statut' => StatutProgramme::Archive]);
    $valide = Programme::factory()->create();

    expect(fn () => serviceProgrammeAcad()->rattacherClasse($classe, $brouillon))->toThrow(ValidationException::class)
        ->and(fn () => serviceProgrammeAcad()->rattacherClasse($classe, $archive))->toThrow(ValidationException::class)
        ->and($classe->fresh()->programme_id)->toBeNull()
        ->and(serviceProgrammeAcad()->rattacherClasse($classe, $valide)->fresh()->programme_id)->toBe($valide->id);
});
