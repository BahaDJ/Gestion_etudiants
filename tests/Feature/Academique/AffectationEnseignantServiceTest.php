<?php

use App\Exceptions\ConflitAcademiqueException;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\ProgrammeMatiere;
use App\Services\AffectationEnseignantService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

function serviceAffectationsAcad(): AffectationEnseignantService
{
    return app(AffectationEnseignantService::class);
}

it('creates an assignment with an open end date', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $enseignant = Enseignant::factory()->create();

    $affectation = serviceAffectationsAcad()->affecter($configuration, $enseignant, '2100-09-01');

    expect($affectation->date_debut->toDateString())->toBe('2100-09-01')
        ->and($affectation->date_fin)->toBeNull()
        ->and($affectation->estEnCours())->toBeTrue()
        ->and($affectation->programme_matiere_id)->toBe($configuration->id);
});

it('accepts a single-day assignment', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    $affectation = serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-01', '2100-09-01');

    expect($affectation->date_fin->toDateString())->toBe('2100-09-01');
});

it('rejects an end date before the start date', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    expect(fn () => serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-02', '2100-09-01'))
        ->toThrow(ValidationException::class);
    expect(AffectationEnseignant::query()->count())->toBe(0);
});

it('rejects malformed or impossible dates', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $enseignant = Enseignant::factory()->create();

    foreach (['01/09/2100', '2100-02-30', 'demain', '2100-13-01'] as $date) {
        expect(fn () => serviceAffectationsAcad()->affecter($configuration, $enseignant, $date))->toThrow(ValidationException::class);
    }
});

it('accepts a real leap day and rejects a non-existent one', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $enseignant = Enseignant::factory()->create();

    // 2104 est bissextile ; 2100 ne l'est pas.
    expect(serviceAffectationsAcad()->affecter($configuration, $enseignant, '2104-02-29')->date_debut->toDateString())->toBe('2104-02-29');
    expect(fn () => serviceAffectationsAcad()->affecter(ProgrammeMatiere::factory()->create(), $enseignant, '2100-02-29'))->toThrow(ValidationException::class);
});

it('rejects dates with extra characters or single-digit parts', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $enseignant = Enseignant::factory()->create();

    foreach (['2100-9-1', '2100-09-01 ', '2100-09-01T00:00:00', '2100-09-011', ''] as $date) {
        expect(fn () => serviceAffectationsAcad()->affecter($configuration, $enseignant, $date))->toThrow(ValidationException::class);
    }
});

it('rejects an inactive teacher', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();

    expect(fn () => serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->inactive()->create(), '2100-09-01'))
        ->toThrow(ValidationException::class);
});

it('rejects overlapping assignments on the same subject configuration', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-01', '2101-01-31');

    $autre = Enseignant::factory()->create();

    foreach ([['2100-09-01', '2100-09-01'], ['2101-01-31', null], ['2100-01-01', '2100-09-01'], ['2100-10-01', '2100-12-31'], ['2100-01-01', null]] as [$debut, $fin]) {
        expect(fn () => serviceAffectationsAcad()->affecter($configuration, $autre, $debut, $fin))->toThrow(ConflitAcademiqueException::class);
    }

    expect(AffectationEnseignant::query()->count())->toBe(1);
});

it('rejects any overlap with an open-ended assignment', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-01');

    expect(fn () => serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2150-01-01', '2150-12-31'))
        ->toThrow(ConflitAcademiqueException::class);
});

it('rejects the same teacher on overlapping periods too', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $enseignant = Enseignant::factory()->create();
    serviceAffectationsAcad()->affecter($configuration, $enseignant, '2100-09-01', '2101-01-31');

    expect(fn () => serviceAffectationsAcad()->affecter($configuration, $enseignant, '2101-01-15', '2101-06-30'))
        ->toThrow(ConflitAcademiqueException::class);
});

it('accepts adjacent periods and assignments on other configurations', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $autreConfiguration = ProgrammeMatiere::factory()->create();
    $enseignant = Enseignant::factory()->create();

    serviceAffectationsAcad()->affecter($configuration, $enseignant, '2100-09-01', '2101-01-31');
    serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2101-02-01');
    serviceAffectationsAcad()->affecter($autreConfiguration, $enseignant, '2100-09-01');

    expect(AffectationEnseignant::query()->count())->toBe(3);
});

it('replaces a teacher, closes the previous assignment the day before and keeps the history', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $ancien = Enseignant::factory()->create();
    $nouveau = Enseignant::factory()->create();
    $premiere = serviceAffectationsAcad()->affecter($configuration, $ancien, '2100-09-01');

    $seconde = serviceAffectationsAcad()->remplacer($premiere, $nouveau, '2101-02-01');

    $historique = serviceAffectationsAcad()->historique($configuration);

    expect($historique)->toHaveCount(2)
        ->and($historique[0]->enseignant->is($ancien))->toBeTrue()
        ->and($historique[0]->date_debut->toDateString())->toBe('2100-09-01')
        ->and($historique[0]->date_fin->toDateString())->toBe('2101-01-31')
        ->and($historique[1]->is($seconde))->toBeTrue()
        ->and($historique[1]->enseignant->is($nouveau))->toBeTrue()
        ->and($historique[1]->date_debut->toDateString())->toBe('2101-02-01')
        ->and($historique[1]->date_fin)->toBeNull();
});

it('keeps the end date of a bounded assignment when replacing the teacher', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $premiere = serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-01', '2101-06-30');

    $seconde = serviceAffectationsAcad()->remplacer($premiere, Enseignant::factory()->create(), '2101-01-01');

    expect($seconde->date_fin->toDateString())->toBe('2101-06-30')
        ->and($premiere->fresh()->date_fin->toDateString())->toBe('2100-12-31');
});

it('supports several successive replacements', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $a = serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-01');
    $b = serviceAffectationsAcad()->remplacer($a, Enseignant::factory()->create(), '2101-02-01');
    serviceAffectationsAcad()->remplacer($b, Enseignant::factory()->create(), '2101-09-01');

    expect(serviceAffectationsAcad()->historique($configuration))->toHaveCount(3);
});

it('refuses a replacement by the same teacher', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $enseignant = Enseignant::factory()->create();
    $affectation = serviceAffectationsAcad()->affecter($configuration, $enseignant, '2100-09-01');

    expect(fn () => serviceAffectationsAcad()->remplacer($affectation, $enseignant, '2101-02-01'))->toThrow(ValidationException::class);
    expect(AffectationEnseignant::query()->count())->toBe(1);
});

it('refuses a replacement effective on or before the start, or after a bounded end', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $affectation = serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-01', '2101-01-31');
    $nouveau = Enseignant::factory()->create();

    foreach (['2100-09-01', '2100-08-01', '2101-02-01'] as $date) {
        expect(fn () => serviceAffectationsAcad()->remplacer($affectation, $nouveau, $date))->toThrow(ValidationException::class);
    }

    expect(AffectationEnseignant::query()->count())->toBe(1)
        ->and($affectation->fresh()->date_fin->toDateString())->toBe('2101-01-31');
});

it('leaves neighbouring assignments untouched when replacing a bounded assignment', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $x = serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-01', '2100-12-31');
    $y = serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2101-01-01');

    // Le remplacement de x reprend sa fin (2100-12-31) : il ne touche pas y.
    $z = serviceAffectationsAcad()->remplacer($x, Enseignant::factory()->create(), '2100-10-01');

    expect($z->date_fin->toDateString())->toBe('2100-12-31')
        ->and($y->fresh()->date_debut->toDateString())->toBe('2101-01-01')
        ->and($y->fresh()->date_fin)->toBeNull()
        ->and(serviceAffectationsAcad()->historique($configuration))->toHaveCount(3);
});

it('finds the assignment in force on a given date', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $a = Enseignant::factory()->create();
    $b = Enseignant::factory()->create();
    $premiere = serviceAffectationsAcad()->affecter($configuration, $a, '2100-09-01');
    serviceAffectationsAcad()->remplacer($premiere, $b, '2101-02-01');

    expect(serviceAffectationsAcad()->enVigueur($configuration, '2100-10-15')->enseignant->is($a))->toBeTrue()
        ->and(serviceAffectationsAcad()->enVigueur($configuration, '2101-01-31')->enseignant->is($a))->toBeTrue()
        ->and(serviceAffectationsAcad()->enVigueur($configuration, '2101-02-01')->enseignant->is($b))->toBeTrue()
        ->and(serviceAffectationsAcad()->enVigueur($configuration, '2100-08-31'))->toBeNull()
        ->and(serviceAffectationsAcad()->enVigueur($configuration, Carbon::parse('2300-01-01'))->enseignant->is($b))->toBeTrue();
});

it('never stores the assignment on the subject itself', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    serviceAffectationsAcad()->affecter($configuration, Enseignant::factory()->create(), '2100-09-01');

    expect($configuration->matiere->fresh()->enseignant_id)->toBeNull();
});
