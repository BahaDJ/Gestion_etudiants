<?php

use App\Models\Note;
use App\Models\User;

/**
 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
 */
function appelsNotes(Note $cible): array
{
    return [
        'GET liste' => ['getJson', '/api/notes', []],
        'GET détail' => ['getJson', "/api/notes/{$cible->id}", []],
        'GET détail inexistant' => ['getJson', '/api/notes/999999', []],
        'POST création' => ['postJson', '/api/notes', ['etudiant_id' => $cible->etudiant_id, 'matiere_id' => $cible->matiere_id, 'type' => 'DS', 'valeur' => 1]],
        'PUT' => ['putJson', "/api/notes/{$cible->id}", ['valeur' => 1, 'type' => 'DS']],
        'PATCH' => ['patchJson', "/api/notes/{$cible->id}", ['valeur' => 1]],
        'DELETE' => ['deleteJson', "/api/notes/{$cible->id}", []],
        'GET notes étudiant' => ['getJson', "/api/etudiants/{$cible->etudiant_id}/notes", []],
        'GET moyenne étudiant' => ['getJson', "/api/etudiants/{$cible->etudiant_id}/moyenne", []],
        'GET moyenne inexistant' => ['getJson', '/api/etudiants/999999/moyenne', []],
        'GET classes' => ['getJson', '/api/classes', []],
        'GET enseignants' => ['getJson', '/api/enseignants', []],
        'GET statistiques' => ['getJson', '/api/statistiques', []],
    ];
}

it('rejects unauthenticated requests with 401 on every endpoint', function (): void {
    $cible = Note::factory()->create(['valeur' => 10]);

    foreach (appelsNotes($cible) as [$methode, $url, $donnees]) {
        $this->{$methode}($url, $donnees)->assertUnauthorized();
    }

    expect((float) $cible->fresh()->valeur)->toBe(10.0)->and(Note::query()->count())->toBe(1);
});

it('rejects teachers and students with 403 on every endpoint', function (string $etat): void {
    $cible = Note::factory()->create(['valeur' => 10]);
    $this->actingAs(User::factory()->{$etat}()->create());

    foreach (appelsNotes($cible) as [$methode, $url, $donnees]) {
        $this->{$methode}($url, $donnees)->assertForbidden()->assertJsonPath('message', 'Action non autorisée.');
    }

    expect((float) $cible->fresh()->valeur)->toBe(10.0)->and(Note::query()->count())->toBe(1);
})->with(['enseignant', 'etudiant']);
