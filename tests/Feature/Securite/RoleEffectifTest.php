<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Les droits viennent uniquement de user_roles. La colonne historique users.role est gelée et ignorée :
 * la modifier directement en base (pgAdmin…) ne doit rien changer.
 */
function seConnecter(User $user): void
{
    test()->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
}

function remplacerRoles(User $user, Role ...$roles): void
{
    DB::table('user_roles')->where('user_id', $user->id)->delete();
    foreach ($roles as $role) {
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $role->value]);
    }
}

it('ignores the legacy users.role column in both directions', function (): void {
    $admin = User::factory()->admin()->create();
    DB::table('users')->where('id', $admin->id)->update(['role' => 'etudiant']);
    seConnecter($admin);

    $this->get(route('dashboard'))->assertOk()->assertSee('Notes par type')->assertDontSee('Accès restreint');
    $this->get(route('etudiants.index'))->assertOk();
    $this->post(route('logout'));

    $etudiant = User::factory()->etudiant()->create();
    DB::table('users')->where('id', $etudiant->id)->update(['role' => 'admin']);
    seConnecter($etudiant);

    $this->get(route('dashboard'))->assertOk()->assertSee(route('mon-dossier'))->assertDontSee('Notes par type');
    $this->get(route('etudiants.index'))->assertForbidden();
    $this->getJson(route('api.etudiants.index'))->assertForbidden();
});

it('applies a change of user_roles at the next authentication', function (): void {
    $user = User::factory()->admin()->create();
    seConnecter($user);
    $this->get(route('dashboard'))->assertSee('Notes par type');
    $this->post(route('logout'));

    remplacerRoles($user, Role::Etudiant);
    seConnecter($user);
    $this->get(route('dashboard'))->assertOk()->assertSee(route('mon-dossier'))->assertDontSee('Notes par type');
    $this->get(route('etudiants.index'))->assertForbidden();
    $this->get(route('utilisateurs.index'))->assertForbidden();
    $this->post(route('logout'));

    remplacerRoles($user, Role::Enseignant);
    seConnecter($user);
    $this->get(route('dashboard'))->assertOk()->assertSee(route('mes-affectations'))->assertDontSee('Notes par type');
    $this->get(route('mes-affectations'))->assertOk();
    $this->get(route('notes.index'))->assertForbidden();
});

it('refuses authentication to a deactivated account, administrators included', function (): void {
    $user = User::factory()->admin()->create(['actif' => false]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('builds the sidebar from the permissions of each role', function (Role $role, array $visibles): void {
    $tous = ['etudiants.index', 'matieres.index', 'notes.index', 'programmes.index', 'classes.index', 'enseignants.index', 'utilisateurs.index', 'mes-affectations', 'mon-dossier'];
    $this->actingAs(User::factory()->avecRoles($role)->create());

    // Page sans contenu métier : seuls les liens de la barre latérale pointent vers ces routes.
    $page = $this->get(route('profile.edit'))->assertOk();

    foreach ($tous as $route) {
        in_array($route, $visibles, true) ? $page->assertSee(route($route)) : $page->assertDontSee(route($route));
    }
})->with([
    'super-administrateur' => [Role::SuperAdmin, ['utilisateurs.index']],
    'administrateur académique' => [Role::AdminAcademique, ['etudiants.index', 'matieres.index', 'notes.index', 'programmes.index', 'classes.index', 'enseignants.index', 'utilisateurs.index']],
    'scolarité' => [Role::Scolarite, ['etudiants.index', 'matieres.index', 'notes.index', 'classes.index', 'enseignants.index']],
    'coordinateur' => [Role::Coordinateur, ['programmes.index']],
    'enseignant' => [Role::Enseignant, ['mes-affectations']],
    'étudiant' => [Role::Etudiant, ['mon-dossier']],
]);

it('documents the legacy column in the database', function (): void {
    expect(DB::scalar("SELECT col_description('users'::regclass, (SELECT attnum FROM pg_attribute WHERE attrelid = 'users'::regclass AND attname = 'role'))"))
        ->toContain('jamais lue');
});
