<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Note;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Chaque route d'administration est appelée directement en HTTP (sans interface),
 * comme le ferait un client malveillant.
 *
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function appelsEtudiants(Etudiant $cible): array
{
    $classe = Classe::factory()->create();

    return [
        'GET liste' => ['getJson', '/api/etudiants', []],
        'GET détail' => ['getJson', "/api/etudiants/{$cible->id}", []],
        'GET détail inexistant' => ['getJson', '/api/etudiants/999999', []],
        'POST création' => ['postJson', '/api/etudiants', ['nom' => 'A', 'prenom' => 'B', 'email' => 'pirate@exemple.tn', 'classe_id' => $classe->id]],
        'POST avec rôle admin' => ['postJson', '/api/etudiants', ['nom' => 'A', 'prenom' => 'B', 'email' => 'pirate2@exemple.tn', 'classe_id' => $classe->id, 'role' => 'admin']],
        'PUT' => ['putJson', "/api/etudiants/{$cible->id}", ['nom' => 'Piraté', 'prenom' => 'X', 'email' => 'x@exemple.tn', 'classe_id' => $classe->id]],
        'PATCH' => ['patchJson', "/api/etudiants/{$cible->id}", ['nom' => 'Piraté']],
        'PATCH inexistant' => ['patchJson', '/api/etudiants/999999', ['nom' => 'Piraté']],
        'DELETE' => ['deleteJson', "/api/etudiants/{$cible->id}", []],
        'DELETE inexistant' => ['deleteJson', '/api/etudiants/999999', []],
    ];
}

it('rejects unauthenticated requests with 401 on every endpoint', function (): void {
    $cible = Etudiant::factory()->create(['nom' => 'Intact']);

    foreach (appelsEtudiants($cible) as $libelle => [$methode, $url, $donnees]) {
        $this->{$methode}($url, $donnees)->assertUnauthorized();
    }

    expect($cible->fresh()->nom)->toBe('Intact');
});

it('forbids non-admin roles on every endpoint and changes nothing', function (UserRole $role): void {
    $cible = Etudiant::factory()->create(['nom' => 'Intact']);
    Note::factory()->for($cible)->create();
    $avant = Etudiant::query()->count();

    $this->actingAs(User::factory()->create(['role' => $role]));

    foreach (appelsEtudiants($cible) as $libelle => [$methode, $url, $donnees]) {
        $this->{$methode}($url, $donnees)->assertForbidden();
    }

    expect($cible->fresh()->nom)->toBe('Intact')
        ->and(Etudiant::query()->count())->toBe($avant)
        ->and(Etudiant::query()->where('email', 'like', 'pirate%')->exists())->toBeFalse();
})->with([UserRole::Etudiant, UserRole::Enseignant]);

it('does not let a student modify their own student record', function (): void {
    $compte = User::factory()->etudiant()->create(['email' => 'moi@exemple.tn']);
    $monDossier = Etudiant::factory()->create(['email' => 'moi@exemple.tn', 'nom' => 'Origine']);

    $this->actingAs($compte)
        ->patchJson(route('api.etudiants.update', $monDossier), ['nom' => 'Modifié'])
        ->assertForbidden();

    expect($monDossier->fresh()->nom)->toBe('Origine');
});

it('does not let a student modify another student record', function (): void {
    $compte = User::factory()->etudiant()->create();
    $autre = Etudiant::factory()->create(['nom' => 'Origine']);

    $this->actingAs($compte)
        ->putJson(route('api.etudiants.update', $autre), ['nom' => 'X', 'prenom' => 'Y', 'email' => 'z@exemple.tn', 'classe_id' => $autre->classe_id])
        ->assertForbidden();

    expect($autre->fresh()->nom)->toBe('Origine');
});

it('keeps error responses free of internal details', function (): void {
    $this->actingAs(User::factory()->enseignant()->create())
        ->getJson('/api/etudiants')
        ->assertForbidden()
        ->assertExactJson(['message' => 'Action non autorisée.']);

    auth()->logout();

    $this->getJson('/api/etudiants')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Authentification requise.']);
});

it('enforces the policy independently of the route middleware', function (): void {
    $etudiant = Etudiant::factory()->create();
    $admin = User::factory()->admin()->create();
    $enseignant = User::factory()->enseignant()->create();

    expect($admin->can('viewAny', Etudiant::class))->toBeTrue()
        ->and($admin->can('view', $etudiant))->toBeTrue()
        ->and($admin->can('create', Etudiant::class))->toBeTrue()
        ->and($admin->can('update', $etudiant))->toBeTrue()
        ->and($admin->can('delete', $etudiant))->toBeTrue()
        ->and($enseignant->can('viewAny', Etudiant::class))->toBeFalse()
        ->and($enseignant->can('view', $etudiant))->toBeFalse()
        ->and($enseignant->can('create', Etudiant::class))->toBeFalse()
        ->and($enseignant->can('update', $etudiant))->toBeFalse()
        ->and($enseignant->can('delete', $etudiant))->toBeFalse();
});

// ---------------------------------------------------------------- Rôles

it('gives new users the least-privileged role', function (): void {
    $user = User::query()->create(['name' => 'N', 'email' => 'n@exemple.tn', 'password' => 'Mot-de-passe-1!']);

    expect($user->refresh()->role)->toBe(UserRole::Etudiant);
});

it('ignores a role submitted through mass assignment', function (): void {
    $user = User::query()->create(['name' => 'N', 'email' => 'n@exemple.tn', 'password' => 'Mot-de-passe-1!', 'role' => 'admin']);

    expect((new User)->isFillable('role'))->toBeFalse()
        ->and($user->refresh()->role)->toBe(UserRole::Etudiant)
        ->and($user->roles())->toBe([])
        ->and($user->aPermission(...Permission::administration()))->toBeFalse();
});

it('does not let users change their own role through profile updates', function (): void {
    $user = User::factory()->etudiant()->create();

    $user->update(['name' => 'Nouveau nom', 'role' => 'admin']);

    expect($user->refresh()->role)->toBe(UserRole::Etudiant)->and($user->name)->toBe('Nouveau nom');
});

it('rejects roles outside the enum at database level', function (): void {
    $user = User::factory()->create();

    expect(fn () => DB::table('users')->where('id', $user->id)->update(['role' => 'superadmin']))
        ->toThrow(QueryException::class);
});
