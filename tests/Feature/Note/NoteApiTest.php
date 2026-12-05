<?php

use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

/**
 * @return array{0: ProgrammeMatiere, 1: Etudiant}
 */
function contexteNoteApi(): array
{
    $programme = Programme::factory()->create();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id]);
    $configuration = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id]);
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);

    return [$configuration, Etudiant::factory()->create(['classe_id' => $classe->id])];
}

// ---------------------------------------------------------------- Création (chemin programme)

it('creates a grade on a program subject and returns 201', function (): void {
    [$configuration, $etudiant] = contexteNoteApi();

    $this->postJson(route('api.notes.store'), [
        'etudiant_id' => $etudiant->id,
        'programme_matiere_id' => $configuration->id,
        'type' => 'DS',
        'valeur' => 14.5,
    ])
        ->assertCreated()
        ->assertJsonPath('data.valeur', 14.5)
        ->assertJsonPath('data.type', 'DS')
        ->assertJsonPath('data.programme_matiere_id', $configuration->id)
        ->assertJsonPath('data.matiere_id', $configuration->matiere_id)
        ->assertJsonStructure(['data' => ['id', 'etudiant_id', 'etudiant' => ['id', 'nom', 'prenom'], 'matiere_id', 'matiere' => ['id', 'intitule'], 'programme_matiere_id', 'valeur', 'type', 'created_at', 'updated_at']]);

    expect(Note::query()->count())->toBe(1);
});

it('accepts the type in any case and a decimal string value', function (): void {
    [$configuration, $etudiant] = contexteNoteApi();

    $this->postJson(route('api.notes.store'), [
        'etudiant_id' => $etudiant->id,
        'programme_matiere_id' => $configuration->id,
        'type' => ' examen ',
        'valeur' => '12.25',
    ])->assertCreated()->assertJsonPath('data.type', 'EXAMEN')->assertJsonPath('data.valeur', 12.25);
});

it('accepts the boundary values 0 and 20', function (float|int $valeur): void {
    [$configuration, $etudiant] = contexteNoteApi();

    $this->postJson(route('api.notes.store'), [
        'etudiant_id' => $etudiant->id,
        'programme_matiere_id' => $configuration->id,
        'type' => 'TP',
        'valeur' => $valeur,
    ])->assertCreated();
})->with([0, 20, 7.5]);

it('rejects invalid grade values with 422 and a clear message', function (mixed $valeur): void {
    [$configuration, $etudiant] = contexteNoteApi();

    $this->postJson(route('api.notes.store'), [
        'etudiant_id' => $etudiant->id,
        'programme_matiere_id' => $configuration->id,
        'type' => 'DS',
        'valeur' => $valeur,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['valeur']);

    expect(Note::query()->count())->toBe(0);
})->with([-1, -0.01, 20.01, 21, 100, 'abc', '10.555', '', null, true]);

it('rejects an unknown grade type', function (): void {
    [$configuration, $etudiant] = contexteNoteApi();

    $this->postJson(route('api.notes.store'), [
        'etudiant_id' => $etudiant->id,
        'programme_matiere_id' => $configuration->id,
        'type' => 'RATTRAPAGE',
        'valeur' => 10,
    ])->assertUnprocessable()->assertJsonValidationErrors(['type']);
});

it('rejects missing required fields', function (): void {
    $this->postJson(route('api.notes.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['etudiant_id', 'type', 'valeur', 'programme_matiere_id', 'matiere_id']);
});

it('rejects a nonexistent student, program subject or subject', function (): void {
    [$configuration, $etudiant] = contexteNoteApi();

    $this->postJson(route('api.notes.store'), ['etudiant_id' => 999999, 'programme_matiere_id' => $configuration->id, 'type' => 'DS', 'valeur' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors(['etudiant_id']);

    $this->postJson(route('api.notes.store'), ['etudiant_id' => $etudiant->id, 'programme_matiere_id' => 999999, 'type' => 'DS', 'valeur' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors(['programme_matiere_id']);

    $this->postJson(route('api.notes.store'), ['etudiant_id' => $etudiant->id, 'matiere_id' => 999999, 'type' => 'DS', 'valeur' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors(['matiere_id']);

    expect(Note::query()->count())->toBe(0);
});

it('rejects a subject outside the program of the student class', function (): void {
    [, $etudiant] = contexteNoteApi();
    $autre = ProgrammeMatiere::factory()->create();

    $this->postJson(route('api.notes.store'), ['etudiant_id' => $etudiant->id, 'programme_matiere_id' => $autre->id, 'type' => 'DS', 'valeur' => 10])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['programme_matiere_id']);
});

it('rejects programme_matiere_id and matiere_id sent together', function (): void {
    [$configuration, $etudiant] = contexteNoteApi();

    $this->postJson(route('api.notes.store'), [
        'etudiant_id' => $etudiant->id,
        'programme_matiere_id' => $configuration->id,
        'matiere_id' => $configuration->matiere_id,
        'type' => 'DS',
        'valeur' => 10,
    ])->assertUnprocessable()->assertJsonValidationErrors(['programme_matiere_id']);
});

it('refuses mass assignment of protected fields', function (): void {
    [$configuration, $etudiant] = contexteNoteApi();

    $this->postJson(route('api.notes.store'), [
        'id' => 5, 'created_at' => '2020-01-01',
        'etudiant_id' => $etudiant->id, 'programme_matiere_id' => $configuration->id, 'type' => 'DS', 'valeur' => 10,
    ])->assertUnprocessable()->assertJsonValidationErrors(['id', 'created_at']);
});

// ---------------------------------------------------------------- Création (chemin historique)

it('creates a historical grade on a subject for a student whose class has no program', function (): void {
    $etudiant = Etudiant::factory()->create();
    $matiere = Matiere::factory()->create();

    $this->postJson(route('api.notes.store'), ['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'type' => 'TP', 'valeur' => 9.5])
        ->assertCreated()
        ->assertJsonPath('data.programme_matiere_id', null)
        ->assertJsonPath('data.matiere_id', $matiere->id);
});

it('refuses the historical path for a student whose class has a program', function (): void {
    [, $etudiant] = contexteNoteApi();
    $matiere = Matiere::factory()->create();

    $this->postJson(route('api.notes.store'), ['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'type' => 'DS', 'valeur' => 10])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['matiere_id']);

    expect(Note::query()->count())->toBe(0);
});

it('refuses an inactive subject on the historical path', function (): void {
    $etudiant = Etudiant::factory()->create();
    $matiere = Matiere::factory()->create(['actif' => false]);

    $this->postJson(route('api.notes.store'), ['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'type' => 'DS', 'valeur' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors(['matiere_id']);
});

// ---------------------------------------------------------------- Lecture

it('lists grades with pagination and filters', function (): void {
    $etudiant = Etudiant::factory()->create();
    $autre = Etudiant::factory()->create();
    $matiere = Matiere::factory()->create();
    Note::factory()->count(3)->create(['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'type' => TypeNote::DS]);
    Note::factory()->create(['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'type' => TypeNote::TP]);
    Note::factory()->count(2)->create(['etudiant_id' => $autre->id, 'type' => TypeNote::DS]);

    $this->getJson(route('api.notes.index', ['per_page' => 2]))
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 6)
        ->assertJsonStructure(['data' => [['id', 'valeur', 'type', 'etudiant', 'matiere']], 'links', 'meta']);

    $this->getJson(route('api.notes.index', ['etudiant_id' => $etudiant->id]))->assertOk()->assertJsonPath('meta.total', 4);
    $this->getJson(route('api.notes.index', ['etudiant_id' => $etudiant->id, 'type' => 'ds']))->assertOk()->assertJsonPath('meta.total', 3);
    $this->getJson(route('api.notes.index', ['matiere_id' => $matiere->id, 'type' => 'TP']))->assertOk()->assertJsonPath('meta.total', 1);
});

it('rejects invalid list filters', function (): void {
    $this->getJson(route('api.notes.index', ['type' => 'XX', 'per_page' => 1000, 'sort_by' => 'password']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['type', 'per_page', 'sort_by']);
});

it('lists the grades of one student through the nested route', function (): void {
    $etudiant = Etudiant::factory()->create();
    Note::factory()->count(2)->create(['etudiant_id' => $etudiant->id]);
    Note::factory()->count(3)->create();

    $this->getJson(route('api.etudiants.notes', $etudiant))
        ->assertOk()->assertJsonPath('meta.total', 2);

    $this->getJson('/api/etudiants/999999/notes')->assertNotFound();
});

it('shows one grade and returns 404 for an unknown one', function (): void {
    $note = Note::factory()->create();

    $this->getJson(route('api.notes.show', $note))->assertOk()->assertJsonPath('data.id', $note->id);
    $this->getJson('/api/notes/999999')->assertNotFound()->assertJsonPath('message', 'Ressource introuvable.');
});

// ---------------------------------------------------------------- Modification / suppression

it('updates the value and the type of a grade', function (): void {
    $note = Note::factory()->create(['valeur' => 10, 'type' => TypeNote::DS]);

    $this->putJson(route('api.notes.update', $note), ['valeur' => 15.75, 'type' => 'examen'])
        ->assertOk()->assertJsonPath('data.valeur', 15.75)->assertJsonPath('data.type', 'EXAMEN');

    $this->patchJson(route('api.notes.update', $note), ['valeur' => 8])
        ->assertOk()->assertJsonPath('data.valeur', 8)->assertJsonPath('data.type', 'EXAMEN');
});

it('rejects invalid updates and leaves the grade untouched', function (): void {
    $note = Note::factory()->create(['valeur' => 10, 'type' => TypeNote::DS]);

    $this->patchJson(route('api.notes.update', $note), ['valeur' => 21])->assertUnprocessable()->assertJsonValidationErrors(['valeur']);
    $this->patchJson(route('api.notes.update', $note), ['valeur' => -1])->assertUnprocessable()->assertJsonValidationErrors(['valeur']);
    $this->patchJson(route('api.notes.update', $note), ['type' => 'XX'])->assertUnprocessable()->assertJsonValidationErrors(['type']);
    $this->patchJson(route('api.notes.update', $note), [])->assertUnprocessable()->assertJsonValidationErrors(['payload']);
    $this->putJson(route('api.notes.update', $note), ['valeur' => 12])->assertUnprocessable()->assertJsonValidationErrors(['type']);

    expect((float) $note->fresh()->valeur)->toBe(10.0)->and($note->fresh()->type)->toBe(TypeNote::DS);
});

it('does not allow changing the student or the subject of a grade', function (): void {
    $note = Note::factory()->create();
    $autre = Etudiant::factory()->create();

    $this->patchJson(route('api.notes.update', $note), ['etudiant_id' => $autre->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['etudiant_id']);
    $this->patchJson(route('api.notes.update', $note), ['matiere_id' => Matiere::factory()->create()->id, 'valeur' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors(['matiere_id']);

    expect($note->fresh()->etudiant_id)->not->toBe($autre->id);
});

it('deletes a grade and returns 404 afterwards', function (): void {
    $note = Note::factory()->create();

    $this->deleteJson(route('api.notes.destroy', $note))->assertNoContent();
    $this->deleteJson(route('api.notes.destroy', $note))->assertNotFound();

    expect(Note::query()->count())->toBe(0);
});

it('lets a student with grades be deleted only after their grades are removed', function (): void {
    $note = Note::factory()->create();

    $this->deleteJson(route('api.etudiants.destroy', $note->etudiant_id))->assertStatus(409);
    $this->deleteJson(route('api.notes.destroy', $note))->assertNoContent();
    $this->deleteJson(route('api.etudiants.destroy', $note->etudiant_id))->assertNoContent();
});

it('filters the grade list by a student search, additively to the existing filters', function (): void {
    $hamdi = Etudiant::factory()->create(['nom' => 'Hamdi']);
    Note::factory()->create(['etudiant_id' => $hamdi->id, 'type' => TypeNote::DS]);
    Note::factory()->create(['etudiant_id' => $hamdi->id, 'type' => TypeNote::TP]);
    Note::factory()->create(['etudiant_id' => Etudiant::factory()->create(['nom' => 'Zribi'])->id, 'type' => TypeNote::DS]);

    $this->getJson(route('api.notes.index'))->assertOk()->assertJsonCount(3, 'data');
    $this->getJson(route('api.notes.index', ['search' => 'HAMD']))->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(route('api.notes.index', ['search' => 'hamdi', 'type' => 'TP']))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(route('api.notes.index', ['search' => str_repeat('a', 101)]))->assertUnprocessable()->assertJsonValidationErrors('search');
});
