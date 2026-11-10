<?php

use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\User;
use App\Services\MatiereService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

it('does not create any record when validation fails', function (): void {
    $matieres = Matiere::query()->count();
    $enseignants = Enseignant::query()->count();

    $this->postJson(route('api.matieres.store'), ['intitule' => 'Seule'])->assertUnprocessable();

    expect(Matiere::query()->count())->toBe($matieres)
        ->and(Enseignant::query()->count())->toBe($enseignants);
});

it('leaves the subject untouched when an update is rejected', function (): void {
    $matiere = Matiere::factory()->create(['intitule' => 'Origine', 'coefficient' => 2]);
    Matiere::factory()->create(['intitule' => 'Pris']);
    $avant = $matiere->fresh()->toArray();

    $this->patchJson(route('api.matieres.update', $matiere), ['coefficient' => 5, 'intitule' => 'pris'])
        ->assertUnprocessable();

    expect($matiere->fresh()->toArray())->toBe($avant);
});

it('does not modify unrelated subjects, teachers, notes or users when updating', function (): void {
    $matiere = Matiere::factory()->create();
    $autre = Matiere::factory()->create();
    Note::factory()->count(2)->for($matiere)->create();
    Note::factory()->for($autre)->create();

    $instantane = fn (): array => [
        'autre' => $autre->fresh()->toArray(),
        'enseignants' => Enseignant::query()->orderBy('id')->get()->toArray(),
        'notes' => Note::query()->orderBy('id')->get()->toArray(),
        'utilisateurs' => User::query()->orderBy('id')->get()->map->only(['id', 'name', 'email', 'role'])->all(),
    ];
    $avant = $instantane();

    $this->patchJson(route('api.matieres.update', $matiere), ['intitule' => 'Seule modifiée', 'coefficient' => 4])->assertOk();

    expect($instantane())->toBe($avant);
});

it('never deletes grades or other subjects when a deletion is refused', function (): void {
    $matiere = Matiere::factory()->create();
    $note = Note::factory()->for($matiere)->create(['valeur' => 13.5]);
    $autre = Matiere::factory()->create();

    $this->deleteJson(route('api.matieres.destroy', $matiere))->assertConflict();

    expect(Matiere::query()->whereKey($matiere->id)->exists())->toBeTrue()
        ->and(Matiere::query()->whereKey($autre->id)->exists())->toBeTrue()
        ->and(Note::query()->whereKey($note->id)->first()->valeur)->toBe('13.50');
});

it('explains why a deletion is refused', function (): void {
    $matiere = Matiere::factory()->create();
    Note::factory()->count(2)->for($matiere)->create();

    $this->deleteJson(route('api.matieres.destroy', $matiere))
        ->assertConflict()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, '2 note(s)'));
});

it('lets the subject be deleted once its grades are gone', function (): void {
    $matiere = Matiere::factory()->create();
    $note = Note::factory()->for($matiere)->create();

    $this->deleteJson(route('api.matieres.destroy', $matiere))->assertConflict();

    $note->delete();

    $this->deleteJson(route('api.matieres.destroy', $matiere))->assertNoContent();
    $this->assertDatabaseMissing('matieres', ['id' => $matiere->id]);
});

it('does not touch the teacher when a subject is deleted', function (): void {
    $matiere = Matiere::factory()->create();

    $this->deleteJson(route('api.matieres.destroy', $matiere))->assertNoContent();

    $this->assertDatabaseHas('enseignants', ['id' => $matiere->enseignant_id]);
});

it('lets the database foreign keys act as the last safeguard against deleting graded subjects', function (): void {
    $avecNote = Matiere::factory()->create();
    Note::factory()->for($avecNote)->create();

    // Les clés étrangères sont déclarées ON DELETE RESTRICT : PostgreSQL signale alors
    // restrict_violation (23001), et non foreign_key_violation (23503, réservé aux insertions
    // ou modifications côté enfant, voir le test sur enseignant_id ci-dessous).
    expect(sqlState(fn () => DB::table('matieres')->where('id', $avecNote->id)->delete()))->toBe('23001');

    expect(Matiere::query()->whereKey($avecNote->id)->exists())->toBeTrue();
});

it('keeps the database unique index effective regardless of case', function (): void {
    $existante = Matiere::factory()->create(['intitule' => 'Algebre']);

    expect(sqlState(fn () => DB::table('matieres')->insert([
        'intitule' => 'ALGEBRE',
        'coefficient' => 1,
        'enseignant_id' => $existante->enseignant_id,
    ])))->toBe('23505');
});

it('keeps the database CHECK constraints effective', function (mixed $coefficient, string $intitule): void {
    $enseignant = Enseignant::factory()->create();

    expect(sqlState(fn () => DB::table('matieres')->insert([
        'intitule' => $intitule,
        'coefficient' => $coefficient,
        'enseignant_id' => $enseignant->id,
    ])))->toBe('23514');
})->with([
    'coefficient nul' => [0, 'Valide'],
    'coefficient négatif' => [-1, 'Valide'],
    'intitulé vide' => [1, '   '],
]);

it('keeps the foreign key to teachers effective', function (): void {
    expect(sqlState(fn () => DB::table('matieres')->insert([
        'intitule' => 'Orpheline',
        'coefficient' => 1,
        'enseignant_id' => 999999,
    ])))->toBe('23503');
});

it('turns a unique-index violation raised under a race into a validation error, not a 500', function (): void {
    // Simule deux requêtes concurrentes : la validation a déjà été passée, l'index de la base tranche.
    $existante = Matiere::factory()->create(['intitule' => 'Course critique']);

    expect(fn () => app(MatiereService::class)->creer([
        'intitule' => 'COURSE CRITIQUE',
        'coefficient' => 1,
        'enseignant_id' => $existante->enseignant_id,
    ]))->toThrow(ValidationException::class);

    expect(Matiere::query()->count())->toBe(1);
});

it('turns a unique-index violation on update into a validation error and leaves the subject untouched', function (): void {
    $matiere = Matiere::factory()->create(['intitule' => 'Origine']);
    Matiere::factory()->create(['intitule' => 'Pris']);

    expect(fn () => app(MatiereService::class)->modifier($matiere, ['intitule' => 'PRIS']))
        ->toThrow(ValidationException::class);

    expect($matiere->fresh()->intitule)->toBe('Origine');
});
