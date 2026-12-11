<?php

use App\Enums\Role;
use App\Models\Enseignant;
use App\Models\Programme;
use App\Models\User;
use App\Notifications\InvitationCompteNotification;
use App\Services\RoleService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function superAdmin(): User
{
    return User::factory()->avecRoles(Role::SuperAdmin)->create();
}

it('lists accounts with all their roles and filters by role and status', function (): void {
    $this->actingAs(superAdmin());
    User::factory()->avecRoles(Role::Enseignant, Role::Coordinateur)->create(['name' => 'Zoé Double']);
    User::factory()->avecRoles(Role::Scolarite)->inactif()->create(['name' => 'Yann Inactif']);

    Livewire::test('pages::utilisateurs.index')
        ->assertSee('Zoé Double')->assertSee('Coordinateur de programme')->assertSee('Enseignant')
        ->set('filtreRole', 'coordinateur')->assertSee('Zoé Double')->assertDontSee('Yann Inactif')
        ->set('filtreRole', '')->set('filtreStatut', 'inactif')->assertSee('Yann Inactif')->assertDontSee('Zoé Double');
});

it('creates an account with roles and sends an activation invitation (never a password, never a reset link)', function (): void {
    Notification::fake();
    $this->actingAs(superAdmin());

    Livewire::test('pages::utilisateurs.index')
        ->call('ouvrirCreation')
        ->set('name', 'Nouvelle Scolarité')->set('email', ' Nouvelle@Exemple.TN ')
        ->set('roles', ['scolarite', 'enseignant'])
        ->call('creer')
        ->assertHasNoErrors()
        ->assertRedirect();

    $user = User::query()->where('email', 'nouvelle@exemple.tn')->firstOrFail();

    expect($user->roles())->toEqualCanonicalizing([Role::Scolarite, Role::Enseignant])->and($user->actif)->toBeTrue()
        ->and($user->active_le)->toBeNull();
    Notification::assertSentTo($user, InvitationCompteNotification::class);
    Notification::assertNotSentTo($user, ResetPassword::class);
});

it('refuses account creation and system roles to an academic administrator', function (): void {
    $this->actingAs(User::factory()->avecRoles(Role::AdminAcademique)->create());
    $cible = User::factory()->avecRoles(Role::Enseignant)->create();

    Livewire::test('pages::utilisateurs.index')->call('ouvrirCreation')->assertForbidden();

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $cible])
        ->call('attribuer', 'coordinateur')->assertHasNoErrors()
        ->call('attribuer', 'super_admin')->assertForbidden();

    expect($cible->refresh()->roles())->toEqualCanonicalizing([Role::Enseignant, Role::Coordinateur]);

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => superAdmin()])
        ->call('attribuer', 'scolarite')->assertForbidden();
});

it('forbids a super administrator from changing their own roles or status from the page', function (): void {
    $moi = superAdmin();
    $this->actingAs($moi);

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $moi])
        ->assertSee('Non modifiable par votre compte', false)
        ->call('attribuer', 'admin_academique')->assertForbidden();

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $moi])->call('basculerStatut')->assertForbidden();
    expect($moi->refresh()->actif)->toBeTrue();
});

it('deactivates and reactivates another account and journals it', function (): void {
    $this->actingAs(superAdmin());
    $cible = User::factory()->avecRoles(Role::Scolarite)->create();

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $cible])
        ->call('basculerStatut')->assertHasNoErrors()
        ->assertSee('Désactivé');

    expect($cible->refresh()->actif)->toBeFalse();

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $cible])->call('basculerStatut')->assertSee('a désactivé le compte');
    expect($cible->refresh()->actif)->toBeTrue();
});

it('manages the coordination scope and the teacher profile link of an account', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $cible = User::factory()->avecRoles(Role::Enseignant, Role::Coordinateur)->create();
    $programme = Programme::factory()->create();
    $fiche = Enseignant::factory()->create(['nom' => 'Fiche', 'prenom' => 'Libre']);

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $cible])
        ->set('programme_id', (string) $programme->id)->call('ajouterCoordination')->assertHasNoErrors()
        ->set('enseignant_id', (string) $fiche->id)->call('lierEnseignant')->assertHasNoErrors()
        ->assertSee('Libre Fiche');

    expect($cible->refresh()->coordonne($programme))->toBeTrue()
        ->and($fiche->refresh()->user_id)->toBe($cible->id);

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $cible])
        ->call('retirerCoordination', $programme->id)
        ->call('retirer', 'coordinateur');

    expect($cible->refresh()->coordonne($programme))->toBeFalse()->and($cible->aRole(Role::Coordinateur))->toBeFalse();
});

it('refuses user and role pages to accounts without the permission', function (Role $role): void {
    $this->actingAs(User::factory()->avecRoles($role)->create());

    $this->get(route('utilisateurs.index'))->assertForbidden();
    $this->get(route('utilisateurs.show', User::factory()->create()))->assertForbidden();
    $this->get(route('roles.index'))->assertForbidden();
})->with([Role::Scolarite, Role::Coordinateur, Role::Enseignant, Role::Etudiant]);

it('describes every role and its permissions read-only', function (): void {
    $this->actingAs(superAdmin());
    User::factory()->avecRoles(Role::Scolarite)->count(2)->create();

    Livewire::test('pages::roles.index')
        ->assertSee('Super-administrateur')->assertSee('Rôle système')
        ->assertSee('Inscrire, transférer ou clôturer une inscription')
        ->assertSee('un super-administrateur uniquement');

    expect(Livewire::test('pages::roles.index')->instance()->effectifs['scolarite'])->toBe(2);
});

it('shows a coordinator only the transition they may request on their programme', function (): void {
    $user = User::factory()->avecRoles(Role::Coordinateur)->create();
    $programme = Programme::factory()->brouillon()->create();
    app(RoleService::class)->coordonner($user, $programme);
    $this->actingAs($user);

    Livewire::test('pages::programmes.cycle-vie', ['programme' => $programme])
        ->assertSee('En revue')
        ->assertDontSee('Valider directement')
        ->assertDontSee('Dupliquer vers une année')
        ->call('demanderActivationDirecte')->assertForbidden();
});
