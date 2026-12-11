<?php

use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\JournalAudit;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

/**
 * @return array{0: ProgrammeMatiere, 1: Etudiant}
 */
function contexteNotesUi(): array
{
    $programme = Programme::factory()->create();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id]);
    $configuration = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id]);
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);

    return [$configuration, Etudiant::factory()->create(['classe_id' => $classe->id])];
}

it('lists and filters grades', function (): void {
    $etudiant = Etudiant::factory()->create(['nom' => 'Hamdi']);
    Note::factory()->create(['etudiant_id' => $etudiant->id, 'type' => TypeNote::TP, 'valeur' => 17]);
    Note::factory()->create(['type' => TypeNote::DS, 'valeur' => 5]);

    Livewire::test('pages::notes.index')
        ->assertSee('Hamdi')
        ->set('filtreEtudiant', (string) $etudiant->id)
        ->assertSee('Hamdi')->assertSee('17,00')->assertDontSee('5,00')
        ->call('reinitialiserFiltres')
        ->set('filtreType', 'DS')->assertSee('5,00')->assertDontSee('17,00');
});

it('filters grades by a student search and keeps the URL student filter', function (): void {
    $hamdi = Etudiant::factory()->create(['nom' => 'Hamdi']);
    Note::factory()->create(['etudiant_id' => $hamdi->id, 'valeur' => 17]);
    Note::factory()->create(['etudiant_id' => Etudiant::factory()->create(['nom' => 'Zribi'])->id, 'valeur' => 5]);

    Livewire::test('pages::notes.index')
        ->set('search', 'hamd')->assertSee('17,00')->assertDontSee('5,00')
        ->call('reinitialiserFiltres')
        ->set('filtreEtudiant', (string) $hamdi->id)->assertSee('Étudiant : Hamdi')->assertDontSee('5,00');
});

it('offers any student in the grade form through the search, beyond the first results', function (): void {
    Etudiant::factory()->count(55)->create(['nom' => 'Aaa']);
    $dernier = Etudiant::factory()->create(['nom' => 'Zzzouhaier']);

    $formulaire = Livewire::test('pages::notes.form')->call('ouvrir');
    expect($formulaire->instance()->etudiants->pluck('id'))->not->toContain($dernier->id);

    $formulaire->set('rechercheEtudiant', 'zzzou');
    expect($formulaire->instance()->etudiants->pluck('id')->all())->toBe([$dernier->id]);

    // L'étudiant choisi reste proposé même si la recherche change ensuite.
    $formulaire->set('etudiant_id', (string) $dernier->id)->set('rechercheEtudiant', 'aaa');
    expect($formulaire->instance()->etudiants->pluck('id'))->toContain($dernier->id);
});

it('sends program-subject grades to the grade sheets and refuses a forged direct entry', function (): void {
    [$configuration, $etudiant] = contexteNotesUi();

    Livewire::test('pages::notes.form')
        ->call('ouvrir', null, $etudiant->id)
        ->assertSet('etudiant_id', (string) $etudiant->id)
        ->assertSee('feuille de notes')
        ->assertSee(route('feuilles.index'))
        // Requête forgée : la propriété est renseignée sans le champ (absent de la page).
        ->set('programme_matiere_id', (string) $configuration->id)
        ->set('type', 'TP')->set('valeur', '15.5')
        ->call('enregistrer')
        ->assertHasErrors('programme_matiere_id')
        ->assertNotDispatched('note-enregistree');

    expect(Note::query()->count())->toBe(0);
});

it('makes program-subject grades read-only in direct management and journals historical changes', function (): void {
    [$configuration, $etudiant] = contexteNotesUi();
    $programme = noteViaFeuille($etudiant, $configuration, 11);
    $historique = Note::factory()->create(['valeur' => 8, 'type' => TypeNote::DS]);

    Livewire::test('pages::notes.index')->assertSeeHtml('aria-label="Modifier la note"')->assertSee('Publiée');
    Livewire::test('pages::notes.form')->call('ouvrir', $programme->id)->assertForbidden();
    Livewire::test('pages::notes.form')->call('demanderSuppression', $programme->id)->assertForbidden();

    Livewire::test('pages::notes.form')->call('ouvrir', $historique->id)->set('valeur', '9')->call('enregistrer')->assertHasNoErrors();
    Livewire::test('pages::notes.form')->call('demanderSuppression', $historique->id)->call('supprimer');

    expect($programme->fresh()->valeur)->toBe('11.00')
        ->and(JournalAudit::query()->where('action', 'note.modifiee')->where('cible_id', $historique->id)->value('details'))
        ->toEqual(['avant' => ['valeur' => '8.00', 'type' => 'DS'], 'apres' => ['valeur' => '9.00', 'type' => 'DS']])
        ->and(JournalAudit::query()->where('action', 'note.supprimee')->where('cible_id', $historique->id)->exists())->toBeTrue();
});

it('records a historical grade for a class without program', function (): void {
    $etudiant = Etudiant::factory()->create();
    $matiere = Matiere::factory()->create();

    Livewire::test('pages::notes.form')
        ->call('ouvrir', null, $etudiant->id)
        ->set('matiere_id', (string) $matiere->id)->set('type', 'DS')->set('valeur', '12')
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect(Note::query()->first())->programme_matiere_id->toBeNull();
});

it('rejects invalid grade values and missing fields in the form', function (string $valeur): void {
    [$configuration, $etudiant] = contexteNotesUi();

    Livewire::test('pages::notes.form')
        ->call('ouvrir', null, $etudiant->id)
        ->set('programme_matiere_id', (string) $configuration->id)
        ->set('type', 'DS')->set('valeur', $valeur)
        ->call('enregistrer')
        ->assertHasErrors(['valeur']);

    expect(Note::query()->count())->toBe(0);
})->with(['-1', '20.01', '21', 'abc', '', '10.555']);

it('requires a student and a subject', function (): void {
    Livewire::test('pages::notes.form')
        ->call('ouvrir')
        ->set('valeur', '10')
        ->call('enregistrer')
        ->assertHasErrors(['etudiant_id', 'programme_matiere_id', 'matiere_id']);
});

it('shows service-level errors in the form', function (): void {
    [, $etudiant] = contexteNotesUi();
    $matiereLibre = Matiere::factory()->create();

    // Chemin historique refusé : la classe de l'étudiant a un programme.
    Livewire::test('pages::notes.form')
        ->call('ouvrir', null, $etudiant->id)
        ->set('matiere_id', (string) $matiereLibre->id)->set('type', 'DS')->set('valeur', '10')
        ->call('enregistrer')
        ->assertHasErrors(['matiere_id']);
});

it('updates the value and type of an existing grade only', function (): void {
    $note = Note::factory()->create(['valeur' => 8, 'type' => TypeNote::DS]);

    Livewire::test('pages::notes.form')
        ->call('ouvrir', $note->id)
        ->assertSet('valeur', '8')->assertSet('type', 'DS')
        ->set('valeur', '13.25')->set('type', 'EXAMEN')
        ->call('enregistrer')
        ->assertHasNoErrors();

    $note->refresh();
    expect((float) $note->valeur)->toBe(13.25)->and($note->type)->toBe(TypeNote::EXAMEN);
});

it('deletes a grade after confirmation', function (): void {
    $note = Note::factory()->create();

    Livewire::test('pages::notes.form')
        ->call('demanderSuppression', $note->id)
        ->assertSet('suppressionId', $note->id)
        ->call('supprimer')
        ->assertDispatched('note-enregistree');

    expect(Note::query()->count())->toBe(0);
});

it('shows the backend-calculated average, mention and status on the student profile', function (): void {
    $etudiant = Etudiant::factory()->create();
    $a = Matiere::factory()->create(['coefficient' => 3]);
    $b = Matiere::factory()->create(['coefficient' => 1]);
    Note::factory()->create(['etudiant_id' => $etudiant->id, 'matiere_id' => $a->id, 'valeur' => 14, 'type' => TypeNote::DS]);
    Note::factory()->create(['etudiant_id' => $etudiant->id, 'matiere_id' => $a->id, 'valeur' => 16, 'type' => TypeNote::EXAMEN]);
    Note::factory()->create(['etudiant_id' => $etudiant->id, 'matiere_id' => $b->id, 'valeur' => 10, 'type' => TypeNote::TP]);

    // (15 × 3 + 10 × 1) / 4 = 13,75
    Livewire::test('pages::etudiants.show', ['etudiant' => $etudiant])
        ->assertSee('13,75')
        ->assertSee('Assez bien')
        ->assertSee('Admis')
        ->assertSee('indicative');
});

it('shows the warning for subjects without coefficient on the student profile', function (): void {
    $etudiant = Etudiant::factory()->create();
    Note::factory()->create([
        'etudiant_id' => $etudiant->id,
        'matiere_id' => Matiere::factory()->sansDonneesHistoriques()->create()->id,
        'valeur' => 11,
    ]);

    Livewire::test('pages::etudiants.show', ['etudiant' => $etudiant])
        ->assertSee('sans coefficient')
        ->assertSee('Non évalué');
});
