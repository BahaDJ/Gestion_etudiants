<?php

use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

it('lists and searches subjects', function (): void {
    Matiere::factory()->create(['intitule' => 'Algorithmique']);
    Matiere::factory()->create(['intitule' => 'Réseaux']);

    Livewire::test('pages::matieres.index')
        ->assertSee('Algorithmique')->assertSee('Réseaux')
        ->set('search', 'algo')->assertSee('Algorithmique')->assertDontSee('Réseaux');
});

it('creates a subject and normalises the title', function (): void {
    $enseignant = Enseignant::factory()->create();

    Livewire::test('pages::matieres.index')
        ->call('ouvrirCreation')
        ->set('intitule', '  Base   de données ')->set('coefficient', '2.5')->set('enseignant_id', (string) $enseignant->id)
        ->call('enregistrer')
        ->assertHasNoErrors();

    $matiere = Matiere::query()->first();
    expect($matiere->intitule)->toBe('Base de données')->and((float) $matiere->coefficient)->toBe(2.5);
});

it('validates the subject form', function (): void {
    Matiere::factory()->create(['intitule' => 'Existante']);
    $enseignant = Enseignant::factory()->create();

    Livewire::test('pages::matieres.index')
        ->call('ouvrirCreation')
        ->call('enregistrer')
        ->assertHasErrors(['intitule', 'coefficient', 'enseignant_id'])
        ->set('intitule', 'existante')->set('coefficient', '0')->set('enseignant_id', (string) $enseignant->id)
        ->call('enregistrer')->assertHasErrors(['intitule', 'coefficient'])
        ->set('intitule', 'Nouvelle')->set('coefficient', '100')->call('enregistrer')->assertHasErrors(['coefficient'])
        ->set('coefficient', '1.234')->call('enregistrer')->assertHasErrors(['coefficient']);

    expect(Matiere::query()->count())->toBe(1);
});

it('edits a subject', function (): void {
    $matiere = Matiere::factory()->create(['intitule' => 'Ancien', 'coefficient' => 1]);

    Livewire::test('pages::matieres.index')
        ->call('ouvrirEdition', $matiere->id)
        ->assertSet('intitule', 'Ancien')
        ->set('intitule', 'Nouveau')->set('coefficient', '3')
        ->call('enregistrer')
        ->assertHasNoErrors();

    expect($matiere->fresh()->intitule)->toBe('Nouveau')->and((float) $matiere->fresh()->coefficient)->toBe(3.0);
});

it('deletes a subject without grades and refuses one with grades', function (): void {
    $libre = Matiere::factory()->create();
    $noteuse = Note::factory()->create()->matiere;

    Livewire::test('pages::matieres.index')
        ->call('demanderSuppression', $libre->id)->call('supprimer')
        ->call('demanderSuppression', $noteuse->id)->call('supprimer');

    expect(Matiere::query()->whereKey($libre->id)->exists())->toBeFalse()
        ->and(Matiere::query()->whereKey($noteuse->id)->exists())->toBeTrue();
});
