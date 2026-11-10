<?php

use App\Enums\UserRole;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\User;

/**
 * Chaque route de gestion des matières est appelée directement en HTTP (sans interface),
 * comme le ferait un client malveillant.
 *
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function appelsMatieres(Matiere $cible): array
{
    $enseignant = Enseignant::factory()->create();
    $complet = ['intitule' => 'Piraté', 'coefficient' => 2, 'enseignant_id' => $enseignant->id];

    return [
        'GET liste' => ['getJson', '/api/matieres', []],
        'GET détail' => ['getJson', "/api/matieres/{$cible->id}", []],
        'GET détail inexistant' => ['getJson', '/api/matieres/999999', []],
        'POST création' => ['postJson', '/api/matieres', $complet],
        'PUT' => ['putJson', "/api/matieres/{$cible->id}", $complet],
        'PATCH' => ['patchJson', "/api/matieres/{$cible->id}", ['intitule' => 'Piraté']],
        'PATCH inexistant' => ['patchJson', '/api/matieres/999999', ['intitule' => 'Piraté']],
        'DELETE' => ['deleteJson', "/api/matieres/{$cible->id}", []],
        'DELETE inexistant' => ['deleteJson', '/api/matieres/999999', []],
    ];
}

it('rejects unauthenticated requests with 401 on every endpoint', function (): void {
    $cible = Matiere::factory()->create(['intitule' => 'Intact']);

    foreach (appelsMatieres($cible) as $libelle => [$methode, $url, $donnees]) {
        $this->{$methode}($url, $donnees)->assertUnauthorized();
    }

    expect($cible->fresh()->intitule)->toBe('Intact')
        ->and(Matiere::query()->where('intitule', 'Piraté')->exists())->toBeFalse();
});

it('forbids non-admin roles on every endpoint and changes nothing', function (UserRole $role): void {
    $cible = Matiere::factory()->create(['intitule' => 'Intact']);
    Note::factory()->for($cible)->create();
    $avant = Matiere::query()->count();

    $this->actingAs(User::factory()->create(['role' => $role]));

    foreach (appelsMatieres($cible) as $libelle => [$methode, $url, $donnees]) {
        $this->{$methode}($url, $donnees)->assertForbidden();
    }

    expect($cible->fresh()->intitule)->toBe('Intact')
        ->and(Matiere::query()->count())->toBe($avant)
        ->and(Matiere::query()->where('intitule', 'Piraté')->exists())->toBeFalse()
        ->and(Note::query()->where('matiere_id', $cible->id)->count())->toBe(1);
})->with([UserRole::Etudiant, UserRole::Enseignant]);

it('lets an admin through every endpoint', function (): void {
    $cible = Matiere::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->getJson('/api/matieres')->assertOk();
    $this->getJson("/api/matieres/{$cible->id}")->assertOk();
    $this->postJson('/api/matieres', ['intitule' => 'Nouvelle', 'coefficient' => 1, 'enseignant_id' => Enseignant::factory()->create()->id])->assertCreated();
    $this->patchJson("/api/matieres/{$cible->id}", ['coefficient' => 3])->assertOk();
    $this->putJson("/api/matieres/{$cible->id}", ['intitule' => 'Remplacée', 'coefficient' => 2, 'enseignant_id' => $cible->enseignant_id])->assertOk();
    $this->deleteJson("/api/matieres/{$cible->id}")->assertNoContent();
});

it('does not let a teacher modify the subject they teach', function (): void {
    $enseignant = Enseignant::factory()->create(['email' => 'prof@exemple.tn']);
    $matiere = Matiere::factory()->for($enseignant)->create(['coefficient' => 2]);
    $compte = User::factory()->enseignant()->create(['email' => 'prof@exemple.tn']);

    $this->actingAs($compte)
        ->patchJson(route('api.matieres.update', $matiere), ['coefficient' => 20])
        ->assertForbidden();

    $this->deleteJson(route('api.matieres.destroy', $matiere))->assertForbidden();

    expect($matiere->fresh()->coefficient)->toBe('2.00');
    $this->assertDatabaseHas('matieres', ['id' => $matiere->id]);
});

it('keeps error responses free of internal details', function (): void {
    $this->actingAs(User::factory()->enseignant()->create())
        ->getJson('/api/matieres')
        ->assertForbidden()
        ->assertExactJson(['message' => 'Action non autorisée.']);

    auth()->logout();

    $this->getJson('/api/matieres')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Authentification requise.']);
});

it('enforces the policy independently of the route middleware', function (): void {
    $matiere = Matiere::factory()->create();
    $admin = User::factory()->admin()->create();

    expect($admin->can('viewAny', Matiere::class))->toBeTrue()
        ->and($admin->can('view', $matiere))->toBeTrue()
        ->and($admin->can('create', Matiere::class))->toBeTrue()
        ->and($admin->can('update', $matiere))->toBeTrue()
        ->and($admin->can('delete', $matiere))->toBeTrue();

    foreach ([User::factory()->enseignant()->create(), User::factory()->etudiant()->create()] as $utilisateur) {
        expect($utilisateur->can('viewAny', Matiere::class))->toBeFalse()
            ->and($utilisateur->can('view', $matiere))->toBeFalse()
            ->and($utilisateur->can('create', Matiere::class))->toBeFalse()
            ->and($utilisateur->can('update', $matiere))->toBeFalse()
            ->and($utilisateur->can('delete', $matiere))->toBeFalse();
    }
});

it('does not trust a role supplied by the client', function (): void {
    $this->actingAs(User::factory()->etudiant()->create());

    $this->postJson('/api/matieres', ['intitule' => 'Pirate', 'coefficient' => 1, 'enseignant_id' => Enseignant::factory()->create()->id, 'role' => 'admin'])
        ->assertForbidden();

    $this->withHeaders(['X-Role' => 'admin'])->getJson('/api/matieres')->assertForbidden();

    expect(Matiere::query()->where('intitule', 'Pirate')->exists())->toBeFalse();
});
