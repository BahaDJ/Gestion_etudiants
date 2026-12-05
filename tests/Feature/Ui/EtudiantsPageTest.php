<?php

use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Note;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

it('lists, searches and filters students', function (): void {
    $classeA = Classe::factory()->create();
    $classeB = Classe::factory()->create();
    Etudiant::factory()->create(['nom' => 'Zouari', 'classe_id' => $classeA->id]);
    Etudiant::factory()->create(['nom' => 'Bensalem', 'classe_id' => $classeB->id]);

    Livewire::test('pages::etudiants.index')
        ->assertSee('Zouari')->assertSee('Bensalem')
        ->set('search', 'zou')->assertSee('Zouari')->assertDontSee('Bensalem')
        ->set('search', '')->set('filtreClasse', (string) $classeB->id)->assertSee('Bensalem')->assertDontSee('Zouari')
        ->set('filtreClasse', '')->set('search', 'introuvable')->assertSee('Aucun résultat');
});

it('creates a student and persists it', function (): void {
    $classe = Classe::factory()->create();

    Livewire::test('pages::etudiants.index')
        ->call('ouvrirCreation')
        ->set('nom', 'Trabelsi')->set('prenom', 'Amel')->set('email', '  Amel.Trabelsi@Example.com ')->set('classe_id', (string) $classe->id)
        ->call('enregistrer')
        ->assertHasNoErrors();

    $etudiant = Etudiant::query()->where('nom', 'Trabelsi')->first();
    expect($etudiant)->not->toBeNull()
        ->and($etudiant->email)->toBe('amel.trabelsi@example.com')
        ->and($etudiant->classe_id)->toBe($classe->id);
});

it('validates the student form', function (): void {
    Etudiant::factory()->create(['email' => 'pris@example.com']);

    Livewire::test('pages::etudiants.index')
        ->call('ouvrirCreation')
        ->call('enregistrer')
        ->assertHasErrors(['nom' => 'required', 'prenom' => 'required', 'email' => 'required', 'classe_id' => 'required'])
        ->set('nom', 'A')->set('prenom', 'B')->set('classe_id', (string) Classe::factory()->create()->id)
        ->set('email', 'pas-un-email')->call('enregistrer')->assertHasErrors(['email'])
        ->set('email', 'PRIS@example.com')->call('enregistrer')->assertHasErrors(['email'])
        ->set('classe_id', '999999')->set('email', 'ok@example.com')->call('enregistrer')->assertHasErrors(['classe_id']);

    expect(Etudiant::query()->count())->toBe(1);
});

it('edits a student without tripping over its own e-mail', function (): void {
    $etudiant = Etudiant::factory()->create(['email' => 'moi@example.com', 'nom' => 'Ancien']);

    Livewire::test('pages::etudiants.index')
        ->call('ouvrirEdition', $etudiant->id)
        ->assertSet('nom', 'Ancien')->assertSet('email', 'moi@example.com')
        ->set('nom', 'Nouveau')
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect($etudiant->fresh()->nom)->toBe('Nouveau');
});

it('deletes a student after confirmation', function (): void {
    $etudiant = Etudiant::factory()->create();

    Livewire::test('pages::etudiants.index')
        ->call('demanderSuppression', $etudiant->id)
        ->assertSet('suppressionId', $etudiant->id)
        ->call('supprimer')
        ->assertSet('suppressionId', null);

    expect(Etudiant::query()->count())->toBe(0);
});

it('refuses to delete a student who has grades', function (): void {
    $note = Note::factory()->create();

    Livewire::test('pages::etudiants.index')
        ->call('demanderSuppression', $note->etudiant_id)
        ->call('supprimer');

    expect(Etudiant::query()->whereKey($note->etudiant_id)->exists())->toBeTrue();
});

it('only sorts on whitelisted columns', function (): void {
    Livewire::test('pages::etudiants.index')
        ->call('trier', 'email')->assertSet('sortBy', 'email')->assertSet('sortDir', 'asc')
        ->call('trier', 'email')->assertSet('sortDir', 'desc')
        ->call('trier', 'password')->assertSet('sortBy', 'email');
});

it('forbids non-administrators from using the component', function (): void {
    $this->actingAs(User::factory()->enseignant()->create());

    Livewire::test('pages::etudiants.index')->assertForbidden();
});

it('lists only students without grades from the dashboard link, combined with search', function (): void {
    $sansNote = Etudiant::factory()->create(['nom' => 'Sansnote']);
    $autre = Etudiant::factory()->create(['nom' => 'Sansnotebis']);
    Note::factory()->create(['etudiant_id' => Etudiant::factory()->create(['nom' => 'Avecnote'])->id]);

    Livewire::withQueryParams(['sans-note' => '1'])
        ->test('pages::etudiants.index')
        ->assertSet('sansNote', true)
        ->assertSee('Sansnote')->assertDontSee('Avecnote')
        ->set('search', 'sansnotebis')->assertSee('Sansnotebis')->assertDontSee($sansNote->email)
        ->call('reinitialiserFiltres')
        ->assertSet('sansNote', false)->assertSee('Avecnote')->assertSee($autre->email);
});
