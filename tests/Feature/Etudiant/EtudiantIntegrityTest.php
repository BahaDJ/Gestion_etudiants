<?php

use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

it('does not create any record when validation fails', function (): void {
    $etudiants = Etudiant::query()->count();
    $utilisateurs = User::query()->count();

    $this->postJson(route('api.etudiants.store'), ['nom' => 'Seul'])->assertUnprocessable();

    expect(Etudiant::query()->count())->toBe($etudiants)
        ->and(User::query()->count())->toBe($utilisateurs);
});

it('leaves the record untouched when an update is rejected', function (): void {
    $etudiant = Etudiant::factory()->create(['nom' => 'Origine']);
    $autre = Etudiant::factory()->create(['email' => 'pris@exemple.tn']);

    $this->patchJson(route('api.etudiants.update', $etudiant), ['nom' => 'Changé', 'email' => 'pris@exemple.tn'])
        ->assertUnprocessable();

    expect($etudiant->fresh()->nom)->toBe('Origine');
});

it('does not modify unrelated students, classes or users when updating', function (): void {
    $etudiant = Etudiant::factory()->create();
    $autre = Etudiant::factory()->create();
    $classe = Classe::factory()->create();
    $utilisateurs = User::query()->get()->map->only(['id', 'name', 'email', 'role'])->all();
    $autreAvant = $autre->fresh()->toArray();

    $this->patchJson(route('api.etudiants.update', $etudiant), ['classe_id' => $classe->id, 'nom' => 'Seul changé'])->assertOk();

    expect($autre->fresh()->toArray())->toBe($autreAvant)
        ->and(User::query()->get()->map->only(['id', 'name', 'email', 'role'])->all())->toBe($utilisateurs);
});

it('never deletes grades when a deletion is refused', function (): void {
    $etudiant = Etudiant::factory()->create();
    $note = Note::factory()->for($etudiant)->create(['valeur' => 13.5]);
    $matieres = Matiere::query()->count();

    $this->deleteJson(route('api.etudiants.destroy', $etudiant))->assertConflict();

    expect(Etudiant::query()->whereKey($etudiant->id)->exists())->toBeTrue()
        ->and(Note::query()->whereKey($note->id)->exists())->toBeTrue()
        ->and(Matiere::query()->count())->toBe($matieres);
});

it('lets the database foreign keys act as the last safeguard against deleting graded students', function (): void {
    $avecNote = Etudiant::factory()->create();
    Note::factory()->for($avecNote)->create();

    // RefreshDatabase enveloppe le test dans une transaction : sous PostgreSQL, une erreur SQL
    // l'aborte (SQLSTATE 25P02). La transaction imbriquée crée un savepoint annulé à l'échec,
    // ce qui permet de continuer à interroger la base après le rejet par la clé étrangère.
    expect(fn () => DB::transaction(
        fn () => DB::table('etudiants')->where('id', $avecNote->id)->delete()
    ))->toThrow(QueryException::class);

    expect(Etudiant::query()->whereKey($avecNote->id)->exists())->toBeTrue();
});

it('keeps the TypeNote enum consistent with the notes.type CHECK constraint', function (): void {
    foreach (TypeNote::cases() as $type) {
        Note::factory()->create(['type' => $type]);
    }

    expect(Note::query()->count())->toBe(count(TypeNote::cases()));

    expect(fn () => DB::table('notes')->insert([
        'etudiant_id' => Etudiant::factory()->create()->id,
        'matiere_id' => Matiere::factory()->create()->id,
        'valeur' => 10,
        'type' => 'ORAL',
    ]))->toThrow(QueryException::class);
});
