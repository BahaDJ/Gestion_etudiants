<?php

use App\Enums\Role;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\JournalAudit;
use App\Models\Matiere;
use App\Models\User;
use Livewire\Livewire;

it('lists active teachers, searches and filters by status and account link', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $lie = Enseignant::factory()->create(['nom' => 'Trabelsi', 'prenom' => 'Sami']);
    $lie->forceFill(['user_id' => User::factory()->avecRoles(Role::Enseignant)->create()->id])->save();
    Enseignant::factory()->create(['nom' => 'Gharbi', 'prenom' => 'Nour']);
    Enseignant::factory()->create(['nom' => 'Ancien', 'actif' => false]);
    AffectationEnseignant::factory()->create(['enseignant_id' => $lie->id]);

    $page = Livewire::test('pages::enseignants.index')->assertSee('Trabelsi')->assertSee('Gharbi')->assertDontSee('Ancien');
    expect($page->instance()->enseignants->firstWhere('id', $lie->id)->affectations_en_cours_count)->toBe(1);

    $page->set('search', 'sami trab')->assertSee('Trabelsi')->assertDontSee('Gharbi')
        ->set('search', '')->set('filtreCompte', 'non_lie')->assertSee('Gharbi')->assertDontSee('Trabelsi')
        ->set('filtreCompte', '')->set('filtreStatut', 'inactifs')->assertSee('Ancien')->assertDontSee('Gharbi')
        ->set('search', 'introuvable')->assertSee('Aucun résultat');
});

it('paginates the teacher list', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    Enseignant::factory()->count(12)->create();

    $page = Livewire::test('pages::enseignants.index')->set('perPage', 10);

    expect($page->instance()->enseignants->total())->toBe(12)->and($page->instance()->enseignants->count())->toBe(10);
});

it('creates a teacher profile from the page and validates duplicates', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::enseignants.index')
        ->call('ouvrirCreation')
        ->set('nom', 'Haddad')->set('prenom', 'Rim')->set('email', 'Rim.Haddad@univ.tn')
        ->call('creer')->assertHasNoErrors()
        ->assertRedirect(route('enseignants.show', Enseignant::query()->where('email', 'rim.haddad@univ.tn')->firstOrFail()));

    Livewire::test('pages::enseignants.index')
        ->call('ouvrirCreation')->set('nom', 'X')->set('prenom', 'Y')->set('email', 'RIM.haddad@univ.tn')->call('creer')
        ->assertHasErrors(['email']);
});

it('shows the profile, assignments and subjects, and edits the profile', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $enseignant = Enseignant::factory()->create(['nom' => 'Mejri', 'prenom' => 'Ali']);
    $affectation = AffectationEnseignant::factory()->create(['enseignant_id' => $enseignant->id, 'date_debut' => '2020-09-01', 'date_fin' => '2021-06-30']);
    Matiere::factory()->create(['enseignant_id' => $enseignant->id, 'intitule' => 'Algèbre linéaire']);

    Livewire::test('pages::enseignants.show', ['enseignant' => $enseignant])
        ->assertSee('Mejri')->assertSee('Algèbre linéaire')->assertSee($affectation->programmeMatiere->matiere->intitule)
        ->assertSee('Terminée')->assertSee('Aucun compte lié')
        ->call('ouvrirEdition')->set('prenom', 'Alia')->call('modifier')->assertHasNoErrors()
        ->assertSee('Alia');

    expect($enseignant->fresh()->prenom)->toBe('Alia');
});

it('links an eligible account after confirmation and unlinks it without losing the profile or assignments', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $enseignant = Enseignant::factory()->create();
    $affectation = AffectationEnseignant::factory()->create(['enseignant_id' => $enseignant->id]);
    $eligible = User::factory()->avecRoles(Role::Enseignant)->create(['name' => 'Compte Éligible']);
    $sansRole = User::factory()->avecRoles(Role::Scolarite)->create(['name' => 'Sans Rôle']);
    $dejaLie = User::factory()->avecRoles(Role::Enseignant)->create(['name' => 'Déjà Lié']);
    Enseignant::factory()->create()->forceFill(['user_id' => $dejaLie->id])->save();

    $page = Livewire::test('pages::enseignants.show', ['enseignant' => $enseignant]);
    expect($page->instance()->comptesEligibles->pluck('id')->all())->toBe([$eligible->id]);

    // Un compte sans le rôle enseignant, injecté dans la requête, est refusé par le service.
    $page->set('user_id', (string) $sansRole->id)->call('demanderLiaison')->call('lier')->assertHasErrors(['user_id']);
    expect($enseignant->fresh()->user_id)->toBeNull();

    $page->set('user_id', '')->call('demanderLiaison')->assertHasErrors(['user_id']);
    $page->set('user_id', (string) $eligible->id)->call('demanderLiaison')->assertHasNoErrors()->call('lier')->assertHasNoErrors()
        ->assertSee('Compte Éligible');
    expect($enseignant->fresh()->user_id)->toBe($eligible->id);

    Livewire::test('pages::enseignants.show', ['enseignant' => $enseignant])->call('demanderDeliaison')->call('delier');

    expect($enseignant->fresh())->not->toBeNull()
        ->and($enseignant->fresh()->user_id)->toBeNull()
        ->and($affectation->fresh()->enseignant_id)->toBe($enseignant->id)
        ->and($eligible->fresh()->actif)->toBeTrue()
        ->and(JournalAudit::query()->whereIn('action', ['enseignant.compte_lie', 'enseignant.compte_delie'])->count())->toBe(2);
});

it('refuses a duplicate link of an account already linked to another profile', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $compte = User::factory()->avecRoles(Role::Enseignant)->create();
    Enseignant::factory()->create()->forceFill(['user_id' => $compte->id])->save();
    $enseignant = Enseignant::factory()->create();

    Livewire::test('pages::enseignants.show', ['enseignant' => $enseignant])
        ->set('user_id', (string) $compte->id)->call('lier')->assertHasErrors(['user_id']);

    expect($enseignant->fresh()->user_id)->toBeNull();
});

it('reports a refused deactivation and keeps the profile active', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $enseignant = Enseignant::factory()->create();
    AffectationEnseignant::factory()->create(['enseignant_id' => $enseignant->id, 'date_debut' => '2020-09-01']);

    Livewire::test('pages::enseignants.show', ['enseignant' => $enseignant])->call('changerStatut');

    expect($enseignant->fresh()->actif)->toBeTrue();
});

it('gives registrars a read-only profile without account identity or management actions', function (): void {
    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    $compte = User::factory()->avecRoles(Role::Enseignant)->create(['name' => 'Identité Privée']);
    $enseignant = Enseignant::factory()->create();
    $enseignant->forceFill(['user_id' => $compte->id])->save();

    Livewire::test('pages::enseignants.index')->assertOk()->call('ouvrirCreation')->assertForbidden();
    Livewire::test('pages::enseignants.show', ['enseignant' => $enseignant])
        ->assertSee('Compte lié')->assertDontSee('Identité Privée')
        ->assertDontSeeHtml('wire:click="demanderDeliaison"')
        ->call('ouvrirEdition')->assertForbidden();
    Livewire::test('pages::enseignants.show', ['enseignant' => $enseignant])->call('delier')->assertForbidden();
    Livewire::test('pages::enseignants.show', ['enseignant' => $enseignant])->call('changerStatut')->assertForbidden();

    expect($enseignant->fresh()->user_id)->toBe($compte->id);
});

it('refuses teacher pages to accounts without structure.voir, including a linked teacher', function (Role $role): void {
    $user = User::factory()->avecRoles($role)->create();
    $enseignant = Enseignant::factory()->create();

    if ($role === Role::Enseignant) {
        $enseignant->forceFill(['user_id' => $user->id])->save();
    }

    $this->actingAs($user);
    $this->get(route('enseignants.index'))->assertForbidden();
    $this->get(route('enseignants.show', $enseignant))->assertForbidden();
})->with([Role::SuperAdmin, Role::Coordinateur, Role::Enseignant, Role::Etudiant]);
