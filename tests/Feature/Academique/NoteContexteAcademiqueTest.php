<?php

use App\Enums\StatutProgramme;
use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Services\MoyenneService;
use App\Services\NoteService;
use Illuminate\Validation\ValidationException;

/**
 * @return array{0: Programme, 1: ProgrammeMatiere, 2: Etudiant}
 */
function contexteNoteAcad(): array
{
    $programme = Programme::factory()->create();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id]);
    $configuration = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id]);
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);
    $etudiant = Etudiant::factory()->create(['classe_id' => $classe->id]);

    return [$programme, $configuration, $etudiant];
}

it('records a grade linked to the exact subject configuration of the student program', function (): void {
    [, $configuration, $etudiant] = contexteNoteAcad();

    $note = app(NoteService::class)->enregistrer($etudiant, $configuration, '12.5', TypeNote::DS);

    expect($note->programme_matiere_id)->toBe($configuration->id)
        ->and($note->matiere_id)->toBe($configuration->matiere_id)
        ->and($note->fresh()->valeur)->toBe('12.50')
        ->and($note->type)->toBe(TypeNote::DS);
});

it('rejects a grade for a subject outside the student program', function (): void {
    [, , $etudiant] = contexteNoteAcad();
    $autre = ProgrammeMatiere::factory()->create();

    expect(fn () => app(NoteService::class)->enregistrer($etudiant, $autre, 12, TypeNote::EXAMEN))->toThrow(ValidationException::class);
    expect(Note::query()->count())->toBe(0);
});

it('rejects a grade when the class of the student has no program', function (): void {
    [, $configuration] = contexteNoteAcad();
    $etudiant = Etudiant::factory()->create();

    expect(fn () => app(NoteService::class)->enregistrer($etudiant, $configuration, 12, TypeNote::TP))->toThrow(ValidationException::class);
});

it('rejects a grade in a draft or archived program', function (): void {
    foreach ([StatutProgramme::Brouillon, StatutProgramme::Archive] as $statut) {
        [$programme, $configuration, $etudiant] = contexteNoteAcad();
        $programme->forceFill(['statut' => $statut])->saveQuietly();

        expect(fn () => app(NoteService::class)->enregistrer($etudiant, $configuration->fresh(), 12, TypeNote::DS))->toThrow(ValidationException::class);
    }
});

it('rejects grades outside 0..20 or with too many decimals', function (): void {
    [, $configuration, $etudiant] = contexteNoteAcad();

    foreach (['-0.01', '20.01', '21', 'abc', '10.555', ''] as $valeur) {
        expect(fn () => app(NoteService::class)->enregistrer($etudiant, $configuration, $valeur, TypeNote::DS))->toThrow(ValidationException::class);
    }

    foreach (['0', '20', '20.00', '0.01'] as $valeur) {
        app(NoteService::class)->enregistrer($etudiant, $configuration, $valeur, TypeNote::DS);
    }

    expect(Note::query()->count())->toBe(4);
});

it('keeps the context of a grade when the student later changes class', function (): void {
    [$programme, $configuration, $etudiant] = contexteNoteAcad();
    $note = app(NoteService::class)->enregistrer($etudiant, $configuration, 14, TypeNote::DS);

    $etudiant->update(['classe_id' => Classe::factory()->create()->id]);

    expect($note->fresh()->programme_matiere_id)->toBe($configuration->id)
        ->and($note->fresh()->programmeMatiere->unite->programme->is($programme))->toBeTrue();
});

it('does not change the legacy average of notes without academic context', function (): void {
    $etudiant = Etudiant::factory()->create();
    $matiere = Matiere::factory()->create(['coefficient' => 2]);
    Note::factory()->create(['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'valeur' => '10.00']);
    Note::factory()->create(['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'valeur' => '14.00']);

    $service = app(MoyenneService::class);

    expect($service->moyenneMatiere($etudiant->notes()->pluck('valeur')->all()))->toBe(12.0)
        ->and($etudiant->notes()->whereNull('programme_matiere_id')->count())->toBe(2);
});
