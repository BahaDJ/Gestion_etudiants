<?php

use App\Enums\Niveau;
use App\Enums\StatutProgramme;
use App\Models\AffectationEnseignant;
use App\Models\AnneeUniversitaire;
use App\Models\Inscription;
use App\Models\JournalAudit;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\RegleEvaluation;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\EditionProgrammeService;
use App\Services\RegleEvaluationService;
use Illuminate\Validation\ValidationException;

function editeur(): EditionProgrammeService
{
    return app(EditionProgrammeService::class);
}

/**
 * @return array{0: Programme, 1: UniteEnseignement, 2: ProgrammeMatiere}
 */
function brouillonStructure(StatutProgramme $statut = StatutProgramme::Brouillon): array
{
    $programme = Programme::factory()->create(['statut' => $statut, 'niveau' => Niveau::L1]);
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'code' => 'UE1', 'semestre' => 1]);
    $ecue = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id, 'ordre' => 1]);

    return [$programme, $unite, $ecue];
}

function actionsJournal(Programme $programme): array
{
    return JournalAudit::query()->where('cible_type', 'programmes')->where('cible_id', $programme->id)->orderBy('id')->pluck('action')->all();
}

beforeEach(fn () => $this->actingAs(User::factory()->admin()->create()));

it('creates a draft and journals it', function (): void {
    $programme = editeur()->creer(['niveau' => 'L2']);

    expect($programme->statut)->toBe(StatutProgramme::Brouillon)
        ->and(actionsJournal($programme))->toBe(['programme.cree'])
        ->and(JournalAudit::query()->where('action', 'programme.cree')->first()->user_id)->toBe(auth()->id());
});

it('edits a draft structure end to end and journals every change on the programme', function (): void {
    [$programme, $unite, $ecue] = brouillonStructure();
    $specialite = Specialite::factory()->create();
    $annee = AnneeUniversitaire::factory()->create();

    editeur()->modifierInformations($programme, ['specialite_id' => $specialite->id, 'annee_universitaire_id' => $annee->id]);
    $nouvelle = editeur()->ajouterUnite($programme, ['code' => 'UE2', 'intitule' => 'Fondamentale', 'semestre' => 2, 'coefficient' => '2.5']);
    editeur()->modifierUnite($unite, ['intitule' => 'Renommée', 'credits' => 4]);
    $ajoutee = editeur()->ajouterMatiere($nouvelle, Matiere::factory()->create(), ['ordre' => 1, 'coefficient' => '1.25', 'heures_cours' => null]);
    editeur()->modifierMatiere($ajoutee, ['code_ecue' => 'ECUE-21']);
    editeur()->retirerMatiere($ecue);
    editeur()->supprimerUnite($unite->fresh());

    expect($programme->fresh()->specialite_id)->toBe($specialite->id)
        ->and($programme->unites()->pluck('code')->all())->toBe(['UE2'])
        ->and($ajoutee->fresh()->code_ecue)->toBe('ECUE-21')
        ->and($ajoutee->fresh()->heures_cours)->toBeNull()
        ->and(ProgrammeMatiere::query()->whereKey($ecue->id)->exists())->toBeFalse()
        ->and(Matiere::query()->whereKey($ecue->matiere_id)->exists())->toBeTrue()
        ->and(actionsJournal($programme))->toBe([
            'programme.modifie', 'programme.unite_ajoutee', 'programme.unite_modifiee', 'programme.ecue_ajoutee',
            'programme.ecue_modifiee', 'programme.ecue_retiree', 'programme.unite_supprimee',
        ])
        ->and(JournalAudit::query()->where('action', 'programme.unite_modifiee')->first()->details['champs'])->toEqualCanonicalizing(['intitule', 'credits']);
});

it('allows the correction workflow and refuses every other non-draft status', function (StatutProgramme $statut, bool $editable): void {
    [$programme, $unite, $ecue] = brouillonStructure($statut);
    $operations = [
        fn () => editeur()->modifierInformations($programme, ['niveau' => 'L1']),
        fn () => editeur()->ajouterUnite($programme, ['code' => 'UEX', 'intitule' => 'X', 'semestre' => 1]),
        fn () => editeur()->modifierUnite($unite, ['intitule' => 'X']),
        fn () => editeur()->ajouterMatiere($unite, Matiere::factory()->create(), ['ordre' => 50]),
        fn () => editeur()->modifierMatiere($ecue, ['code_ecue' => 'X']),
        fn () => editeur()->retirerMatiere($ecue),
    ];

    foreach ($operations as $operation) {
        if ($editable) {
            $operation();
        } else {
            expect($operation)->toThrow(ValidationException::class);
        }
    }

    expect($programme->fresh()->statut)->toBe($statut);

    if (! $editable) {
        expect($unite->fresh()->intitule)->not->toBe('X')
            ->and($programme->unites()->count())->toBe(1)
            ->and(ProgrammeMatiere::query()->whereKey($ecue->id)->exists())->toBeTrue()
            ->and(actionsJournal($programme))->toBe([]);
    }
})->with([
    'brouillon' => [StatutProgramme::Brouillon, true],
    'à corriger' => [StatutProgramme::ACorriger, true],
    'en revue' => [StatutProgramme::EnRevue, false],
    'approuvé' => [StatutProgramme::Approuve, false],
    'validé (actif)' => [StatutProgramme::Valide, false],
    'archivé' => [StatutProgramme::Archive, false],
]);

it('re-reads the status under lock: a stale in-memory draft cannot be edited after submission', function (): void {
    [$programme] = brouillonStructure();
    Programme::query()->whereKey($programme->id)->update(['statut' => StatutProgramme::EnRevue->value]);

    expect($programme->statut)->toBe(StatutProgramme::Brouillon)
        ->and(fn () => editeur()->ajouterUnite($programme, ['code' => 'UEZ', 'intitule' => 'Z', 'semestre' => 1]))->toThrow(ValidationException::class)
        ->and($programme->unites()->count())->toBe(1);
});

it('validates programme identity: year, speciality, level consistency and uniqueness', function (): void {
    [$programme] = brouillonStructure();
    $specialite = Specialite::factory()->create();
    $annee = AnneeUniversitaire::factory()->create();
    Programme::factory()->create(['niveau' => Niveau::L1, 'specialite_id' => $specialite->id, 'annee_universitaire_id' => $annee->id]);
    $inactive = Specialite::factory()->create(['actif' => false]);

    expect(fn () => editeur()->modifierInformations($programme, ['annee_universitaire_id' => 999999]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->modifierInformations($programme, ['specialite_id' => $inactive->id]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->modifierInformations($programme, ['niveau' => 'L4']))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->modifierInformations($programme, ['niveau' => 'L2']))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->modifierInformations($programme, ['specialite_id' => $specialite->id, 'annee_universitaire_id' => $annee->id]))->toThrow(ValidationException::class);

    expect($programme->fresh()->niveau)->toBe(Niveau::L1)
        ->and($programme->fresh()->specialite_id)->not->toBe($specialite->id)
        ->and(actionsJournal($programme))->toBe([]);
});

it('validates UE and ECUE data and rolls back the whole operation on failure', function (): void {
    [$programme, $unite, $ecue] = brouillonStructure();

    expect(fn () => editeur()->ajouterUnite($programme, ['code' => 'UE1', 'intitule' => 'Doublon', 'semestre' => 1]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->ajouterUnite($programme, ['code' => 'UE9', 'intitule' => 'Hors niveau', 'semestre' => 3]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->ajouterUnite($programme, ['code' => 'UE9', 'intitule' => 'Coef', 'semestre' => 1, 'coefficient' => 0]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->ajouterUnite($programme, ['code' => '', 'intitule' => '', 'semestre' => 1]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->modifierUnite($unite, ['semestre' => 5]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->ajouterMatiere($unite, $ecue->matiere, ['ordre' => 2]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->ajouterMatiere($unite, Matiere::factory()->create(), ['ordre' => 1]))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->modifierMatiere($ecue, ['coefficient' => '-1']))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->modifierMatiere($ecue, ['heures_td' => '1.234']))->toThrow(ValidationException::class);

    // Aucune écriture partielle ni entrée de journal orpheline.
    expect($programme->unites()->count())->toBe(1)
        ->and($unite->matieres()->count())->toBe(1)
        ->and($unite->fresh()->semestre)->toBe(1)
        ->and(actionsJournal($programme))->toBe([]);
});

it('never deletes a UE that still has subjects, nor history-bearing subjects', function (): void {
    [$programme, $unite, $ecue] = brouillonStructure();

    expect(fn () => editeur()->supprimerUnite($unite))->toThrow(ValidationException::class);

    AffectationEnseignant::factory()->create(['programme_matiere_id' => $ecue->id]);
    expect(fn () => editeur()->retirerMatiere($ecue))->toThrow(ValidationException::class);

    [, , $noteeEcue] = brouillonStructure();
    Note::factory()->create(['programme_matiere_id' => $noteeEcue->id, 'matiere_id' => $noteeEcue->matiere_id]);
    expect(fn () => editeur()->retirerMatiere($noteeEcue))->toThrow(ValidationException::class);

    expect(UniteEnseignement::query()->whereKey($unite->id)->exists())->toBeTrue()
        ->and(ProgrammeMatiere::query()->whereKey([$ecue->id, $noteeEcue->id])->count())->toBe(2);
});

it('removes the evaluation rules together with a removed ECUE, in one transaction', function (): void {
    [$programme, , $ecue] = brouillonStructure();
    app(RegleEvaluationService::class)->definir($ecue, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]);

    editeur()->retirerMatiere($ecue);

    expect(RegleEvaluation::query()->where('programme_matiere_id', $ecue->id)->count())->toBe(0)
        ->and(JournalAudit::query()->where('action', 'programme.ecue_retiree')->first()->details['regles_supprimees'])->toBe(2);
});

it('leaves registrations and grades untouched when an active programme edit is refused', function (): void {
    [$programme, , $ecue] = brouillonStructure(StatutProgramme::Valide);
    $inscription = Inscription::factory()->create(['programme_id' => $programme->id]);
    $note = Note::factory()->create(['programme_matiere_id' => $ecue->id, 'matiere_id' => $ecue->matiere_id]);
    $avant = [$inscription->fresh()->toArray(), $note->fresh()->toArray(), $ecue->fresh()->toArray()];

    expect(fn () => editeur()->modifierMatiere($ecue, ['coefficient' => '9']))->toThrow(ValidationException::class)
        ->and(fn () => editeur()->retirerMatiere($ecue))->toThrow(ValidationException::class);

    expect([$inscription->fresh()->toArray(), $note->fresh()->toArray(), $ecue->fresh()->toArray()])->toBe($avant);
});
