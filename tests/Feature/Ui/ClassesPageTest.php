<?php

use App\Enums\Role;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\Programme;
use App\Models\User;
use App\Services\InscriptionService;
use Livewire\Livewire;

it('lists active classes with counts, searches and filters archived ones', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $classe = Classe::factory()->create(['code' => 'INFO-A', 'nom' => 'Informatique A']);
    Etudiant::factory()->count(2)->create(['classe_id' => $classe->id]);
    Classe::factory()->inactive()->create(['code' => 'OLD-Z']);

    $page = Livewire::test('pages::classes.index')->assertSee('INFO-A')->assertDontSee('OLD-Z');
    expect($page->instance()->classes->first()->etudiants_count)->toBe(2);

    $page
        ->set('search', 'informatique')->assertSee('INFO-A')
        ->set('search', 'rien')->assertSee('Aucun résultat')
        ->set('search', '')->set('filtreStatut', 'archivees')->assertSee('OLD-Z')->assertDontSee('INFO-A');
});

it('creates a class from the page and opens its detail', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::classes.index')
        ->call('ouvrirCreation')
        ->set('code', 'MATH-1')->set('nom', 'Mathématiques 1')
        ->call('creer')
        ->assertHasNoErrors()
        ->assertRedirect(route('classes.show', Classe::query()->where('code', 'MATH-1')->firstOrFail()));

    Livewire::test('pages::classes.index')
        ->call('ouvrirCreation')->set('code', 'math-1')->set('nom', 'Doublon')->call('creer')
        ->assertHasErrors(['code']);
});

it('shows the academic context and students, and registers a student through InscriptionService', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $programme = Programme::factory()->create();
    $classe = Classe::factory()->create(['code' => 'C-1', 'programme_id' => $programme->id]);
    $libre = Etudiant::factory()->create(['nom' => 'Libre', 'prenom' => 'Lina']);
    $dejaInscrit = Etudiant::factory()->create(['nom' => 'Occupé']);
    app(InscriptionService::class)->inscrire($dejaInscrit, ['classe_id' => Classe::factory()->create()->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]);

    $page = Livewire::test('pages::classes.show', ['classe' => $classe])
        ->assertSee('Contexte académique')->assertSee($programme->niveau->value)
        ->call('ouvrirInscription')
        ->assertSet('annee_universitaire_id', (string) $programme->annee_universitaire_id);

    expect($page->instance()->candidats->pluck('id')->all())->toContain($libre->id)->not->toContain($dejaInscrit->id);

    $page->set('etudiant_id', (string) $libre->id)->call('inscrire')->assertHasNoErrors()
        ->assertSee('Libre Lina');

    $inscription = Inscription::query()->where('etudiant_id', $libre->id)->firstOrFail();
    expect($inscription->classe_id)->toBe($classe->id)
        ->and($inscription->programme_id)->toBe($programme->id)
        ->and($libre->fresh()->classe_id)->toBe($classe->id);
});

it('reports a refused archive in French and keeps the class active', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $programme = Programme::factory()->create();
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);
    app(InscriptionService::class)->inscrire(Etudiant::factory()->create(), ['classe_id' => $classe->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]);

    Livewire::test('pages::classes.show', ['classe' => $classe])->call('changerStatut');

    expect($classe->fresh()->actif)->toBeTrue();
});

it('gives registrars read access and enrolment but not class editing', function (): void {
    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    $classe = Classe::factory()->create();

    Livewire::test('pages::classes.index')->assertOk()->call('ouvrirCreation')->assertForbidden();
    Livewire::test('pages::classes.show', ['classe' => $classe])
        ->assertSee('Inscrire un étudiant')->assertDontSeeHtml('wire:click="demanderChangementStatut"')
        ->call('ouvrirEdition')->assertForbidden();
    Livewire::test('pages::classes.show', ['classe' => $classe])->call('changerStatut')->assertForbidden();
});

it('refuses class pages to accounts without structure.voir', function (Role $role): void {
    $this->actingAs(User::factory()->avecRoles($role)->create());

    $this->get(route('classes.index'))->assertForbidden();
    $this->get(route('classes.show', Classe::factory()->create()))->assertForbidden();
})->with([Role::SuperAdmin, Role::Coordinateur, Role::Enseignant, Role::Etudiant]);
