<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StatutProgramme;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\JournalAudit;
use App\Models\Programme;
use App\Models\User;
use App\Services\CompteEnseignantService;
use App\Services\RoleService;
use App\Services\UtilisateurService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

function compteAvec(Role ...$roles): User
{
    return User::factory()->avecRoles(...$roles)->create();
}

function roles(): RoleService
{
    return app(RoleService::class);
}

// ---------------------------------------------------------------- Migration des rôles existants

it('migrates every legacy role without losing or adding rights, and rolls back cleanly', function (): void {
    $migration = require database_path('migrations/2026_12_05_100000_create_user_roles_tables.php');
    $migration->down();

    $ids = [];
    foreach (['admin', 'enseignant', 'etudiant'] as $role) {
        $ids[$role] = DB::table('users')->insertGetId(['name' => $role, 'email' => "$role@exemple.tn", 'password' => 'x', 'role' => $role]);
    }

    $migration->up();

    $roles = fn (int $id): array => DB::table('user_roles')->where('user_id', $id)->orderBy('role')->pluck('role')->all();

    expect($roles($ids['admin']))->toBe(['admin_academique', 'super_admin'])
        ->and($roles($ids['enseignant']))->toBe(['enseignant'])
        ->and($roles($ids['etudiant']))->toBe(['etudiant'])
        ->and(DB::table('users')->where('id', $ids['admin'])->value('role'))->toBe('admin')
        ->and(DB::table('users')->where('actif', true)->count())->toBe(DB::table('users')->count());
});

it('enforces role values, uniqueness and cascades in the database', function (): void {
    $user = compteAvec(Role::Scolarite);

    expect(sqlState(fn () => DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => 'root'])))->toBe('23514')
        ->and(sqlState(fn () => DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => 'scolarite'])))->toBe('23505');

    $user->delete();
    expect(DB::table('user_roles')->where('user_id', $user->id)->exists())->toBeFalse();
});

// ---------------------------------------------------------------- Permissions effectives

it('grants the union of the permissions of all roles, and nothing to a deactivated account', function (): void {
    $user = compteAvec(Role::Enseignant, Role::Coordinateur);

    expect($user->aPermission(Permission::AffectationsVoirSiennes))->toBeTrue()
        ->and($user->aPermission(Permission::ProgrammesCoordonner))->toBeTrue()
        ->and($user->aPermission(Permission::ProgrammesVoir))->toBeFalse()
        ->and($user->aPermission(Permission::EtudiantsVoir))->toBeFalse();

    $user->forceFill(['actif' => false])->save();
    expect($user->aPermission(Permission::AffectationsVoirSiennes))->toBeFalse();
});

it('never mass-assigns actif or the legacy role', function (): void {
    $user = User::query()->create(['name' => 'N', 'email' => 'n@exemple.tn', 'password' => 'Mot-de-passe-1!', 'actif' => false, 'role' => 'admin']);

    expect($user->refresh()->actif)->toBeTrue()->and($user->roles())->toBe([]);
});

// ---------------------------------------------------------------- Enseignant + coordinateur : isolation par ressource

it('gives a teacher who is also a coordinator exactly their own assignments and their own programmes', function (): void {
    $user = compteAvec(Role::Enseignant, Role::Coordinateur);
    $fiche = Enseignant::factory()->create();
    app(CompteEnseignantService::class)->lier($fiche, $user);
    $affectation = AffectationEnseignant::factory()->create(['enseignant_id' => $fiche->id]);
    AffectationEnseignant::factory()->create();

    $mien = Programme::factory()->brouillon()->create();
    $autre = Programme::factory()->brouillon()->create();
    roles()->coordonner($user, $mien);

    $this->actingAs($user);

    $this->getJson(route('api.mes-affectations'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $affectation->id);
    $this->getJson(route('api.programmes.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mien->id);
    $this->getJson(route('api.programmes.show', $mien))->assertOk();
    $this->getJson(route('api.programmes.show', $autre))->assertForbidden();
    $this->getJson(route('api.programmes.journal', $autre))->assertForbidden();

    // Soumission à la revue de son programme uniquement ; jamais d'approbation, de validation ni de duplication.
    $this->postJson(route('api.programmes.statut', $autre), ['statut' => 'en_revue'])->assertForbidden();
    $this->postJson(route('api.programmes.statut', $mien), ['statut' => 'en_revue'])->assertOk();
    $this->postJson(route('api.programmes.statut', $mien), ['statut' => 'approuve'])->assertForbidden();
    $this->postJson(route('api.programmes.dupliquer', $mien), ['annee_universitaire_id' => $mien->annee_universitaire_id])->assertForbidden();
    expect($mien->refresh()->statut)->toBe(StatutProgramme::EnRevue);

    // Aucun accès à la scolarité ni à la structure.
    $this->getJson(route('api.etudiants.index'))->assertForbidden();
    $this->getJson(route('api.notes.index'))->assertForbidden();
    $this->getJson(route('api.affectations.index', $affectation->programme_matiere_id))->assertForbidden();
    $this->get(route('etudiants.index'))->assertForbidden();
    $this->get(route('programmes.show', $mien))->assertOk();
    $this->get(route('programmes.show', $autre))->assertForbidden();
});

it('drops the coordination scope when the coordinator role is removed', function (): void {
    $user = compteAvec(Role::Coordinateur);
    $programme = Programme::factory()->create();
    roles()->coordonner($user, $programme);
    expect($user->coordonne($programme))->toBeTrue();

    roles()->retirer($user, Role::Coordinateur);

    expect($user->refresh()->coordonne($programme))->toBeFalse()
        ->and(DB::table('programme_coordinateurs')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(fn () => roles()->coordonner($user, $programme))->toThrow(ValidationException::class);
});

it('lets the registrar manage students and registrations but not grades or programmes', function (): void {
    $this->actingAs(compteAvec(Role::Scolarite));
    $etudiant = Etudiant::factory()->create();

    $this->getJson(route('api.etudiants.index'))->assertOk();
    $this->getJson(route('api.etudiants.inscriptions.index', $etudiant))->assertOk();
    $this->getJson(route('api.notes.index'))->assertOk();
    $this->postJson(route('api.notes.store'), [])->assertForbidden();
    $this->getJson(route('api.programmes.index'))->assertForbidden();
    $this->get(route('utilisateurs.index'))->assertForbidden();
});

it('refuses accounts without an administration permission before resolving the resource', function (Role $role): void {
    $this->actingAs(compteAvec($role))->getJson('/api/etudiants/999999')->assertForbidden();
})->with([Role::Etudiant, Role::Enseignant]);

// ---------------------------------------------------------------- Anti-escalade

it('lets an academic administrator assign academic roles only, never system roles nor touch a super administrator', function (): void {
    $acteur = compteAvec(Role::AdminAcademique);
    $cible = compteAvec(Role::Enseignant);
    $super = compteAvec(Role::SuperAdmin);

    expect(Gate::forUser($acteur)->allows('attribuerRole', [$cible, Role::Coordinateur]))->toBeTrue()
        ->and(Gate::forUser($acteur)->allows('attribuerRole', [$cible, Role::Scolarite]))->toBeTrue()
        ->and(Gate::forUser($acteur)->allows('attribuerRole', [$cible, Role::SuperAdmin]))->toBeFalse()
        ->and(Gate::forUser($acteur)->allows('attribuerRole', [$cible, Role::AdminAcademique]))->toBeFalse()
        ->and(Gate::forUser($acteur)->allows('attribuerRole', [$super, Role::Coordinateur]))->toBeFalse()
        ->and(Gate::forUser($acteur)->allows('create', User::class))->toBeFalse()
        ->and(Gate::forUser($acteur)->allows('changerStatut', $cible))->toBeFalse();
});

it('forbids anyone, super administrators included, from changing their own roles or status', function (): void {
    $super = compteAvec(Role::SuperAdmin);

    expect(Gate::forUser($super)->allows('attribuerRole', [$super, Role::AdminAcademique]))->toBeFalse()
        ->and(Gate::forUser($super)->allows('changerStatut', $super))->toBeFalse()
        ->and(Gate::forUser($super)->allows('attribuerRole', [compteAvec(Role::SuperAdmin), Role::AdminAcademique]))->toBeTrue();
});

it('never removes or deactivates the last active super administrator', function (): void {
    $seul = compteAvec(Role::SuperAdmin);

    expect(fn () => roles()->retirer($seul, Role::SuperAdmin))->toThrow(ValidationException::class)
        ->and(fn () => app(UtilisateurService::class)->changerStatut($seul, false))->toThrow(ValidationException::class);

    // Un second super-administrateur désactivé ne compte pas.
    $inactif = compteAvec(Role::SuperAdmin);
    $inactif->forceFill(['actif' => false])->save();
    expect(fn () => roles()->retirer($seul, Role::SuperAdmin))->toThrow(ValidationException::class);

    compteAvec(Role::SuperAdmin);
    roles()->retirer($seul, Role::SuperAdmin);
    expect($seul->refresh()->aRole(Role::SuperAdmin))->toBeFalse();
});

it('refuses the deletion of their own account by the last super administrator', function (): void {
    $seul = compteAvec(Role::SuperAdmin);
    $this->actingAs($seul);

    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertHasErrors('role');

    expect($seul->fresh())->not->toBeNull();
});

// ---------------------------------------------------------------- Comptes désactivés, sessions, journal

it('refuses login to a deactivated account and logs out its open sessions', function (): void {
    $user = User::factory()->admin()->create();
    compteAvec(Role::SuperAdmin);

    $this->actingAs($user)->getJson(route('api.etudiants.index'))->assertOk();

    app(UtilisateurService::class)->changerStatut($user, false);

    $this->getJson(route('api.etudiants.index'))->assertUnauthorized();
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('closes the database sessions and the remember token when a role is withdrawn', function (): void {
    config(['session.driver' => 'database']);
    $user = compteAvec(Role::Scolarite);
    $jeton = $user->remember_token;
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => time()]);

    roles()->retirer($user, Role::Scolarite);

    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and($user->refresh()->remember_token)->not->toBe($jeton);
});

it('journals every role change with its author', function (): void {
    $acteur = compteAvec(Role::AdminAcademique);
    $cible = compteAvec();
    $this->actingAs($acteur);

    roles()->attribuer($cible, Role::Scolarite);
    roles()->attribuer($cible, Role::Scolarite); // idempotent : pas de seconde entrée
    roles()->retirer($cible, Role::Scolarite);

    $entrees = JournalAudit::query()->where('cible_type', 'users')->where('cible_id', $cible->id)->orderBy('id')->get();

    expect($entrees->pluck('action')->all())->toBe(['role.attribue', 'role.retire'])
        ->and($entrees->pluck('user_id')->unique()->all())->toBe([$acteur->id])
        ->and(DB::table('user_roles')->where('user_id', $cible->id)->exists())->toBeFalse();
});

it('keeps existing grade and programme access for migrated administrators', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->getJson(route('api.etudiants.index'))->assertOk();
    $this->getJson(route('api.notes.index'))->assertOk();
    $this->getJson(route('api.programmes.index'))->assertOk();
    $this->get(route('utilisateurs.index'))->assertOk();
    $this->get(route('roles.index'))->assertOk();
});
