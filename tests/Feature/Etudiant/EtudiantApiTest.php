<?php

use App\Enums\Role;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

function donneesEtudiantValides(array $surcharge = []): array
{
    return array_merge([
        'nom' => 'Ben Ali',
        'prenom' => 'Sami',
        'email' => 'sami.benali@etudiant.exemple.tn',
        'classe_id' => Classe::factory()->create()->id,
    ], $surcharge);
}

// ---------------------------------------------------------------- Liste

it('lists students with pagination and class information', function (): void {
    $classe = Classe::factory()->create();
    Etudiant::factory()->count(20)->for($classe)->create();

    $this->getJson(route('api.etudiants.index', ['per_page' => 5]))
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.total', 20)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonStructure(['data' => [['id', 'nom', 'prenom', 'email', 'classe_id', 'classe' => ['id', 'code', 'nom', 'actif'], 'notes_count', 'created_at', 'updated_at']], 'links', 'meta']);
});

it('never exposes account or internal fields', function (): void {
    Etudiant::factory()->create();

    $this->getJson(route('api.etudiants.index'))
        ->assertOk()
        ->assertJsonMissingPath('data.0.password')
        ->assertJsonMissingPath('data.0.user')
        ->assertJsonMissingPath('data.0.role');
});

it('searches by surname, first name, email, full name and class code', function (): void {
    $classe = Classe::factory()->create(['code' => 'ZZ-CLASSE-9']);
    $cible = Etudiant::factory()->for($classe)->create(['nom' => 'Zouaoui', 'prenom' => 'Karima', 'email' => 'k.zouaoui@exemple.tn']);
    Etudiant::factory()->count(3)->create();

    foreach (['zouaoui', 'KARIMA', 'k.zouaoui@', 'karima zouaoui', 'zouaoui karima', 'zz-classe'] as $terme) {
        $this->getJson(route('api.etudiants.index', ['search' => $terme]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cible->id);
    }
});

it('treats LIKE wildcards in the search term literally', function (): void {
    Etudiant::factory()->count(3)->create();

    $this->getJson(route('api.etudiants.index', ['search' => '%']))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('filters by class', function (): void {
    $a = Classe::factory()->create();
    $b = Classe::factory()->create();
    Etudiant::factory()->count(2)->for($a)->create();
    Etudiant::factory()->count(3)->for($b)->create();

    $this->getJson(route('api.etudiants.index', ['classe_id' => $b->id]))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3);
});

it('sorts by an allowed field in both directions', function (): void {
    $classe = Classe::factory()->create();
    foreach (['Charfi', 'Abid', 'Bouaziz'] as $nom) {
        Etudiant::factory()->for($classe)->create(['nom' => $nom]);
    }

    $this->getJson(route('api.etudiants.index', ['sort_by' => 'nom', 'sort_dir' => 'asc']))
        ->assertJsonPath('data.*.nom', ['Abid', 'Bouaziz', 'Charfi']);

    $this->getJson(route('api.etudiants.index', ['sort_by' => 'nom', 'sort_dir' => 'desc']))
        ->assertJsonPath('data.*.nom', ['Charfi', 'Bouaziz', 'Abid']);
});

it('rejects invalid sort, direction, pagination and class filter', function (array $query, string $champ): void {
    $this->getJson(route('api.etudiants.index', $query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);
})->with([
    'tri non autorisé (injection)' => [['sort_by' => 'password; drop table etudiants'], 'sort_by'],
    'tri sur une colonne interne' => [['sort_by' => 'updated_at'], 'sort_by'],
    'sens invalide' => [['sort_dir' => 'sideways'], 'sort_dir'],
    'per_page trop grand' => [['per_page' => 1000], 'per_page'],
    'per_page nul' => [['per_page' => 0], 'per_page'],
    'classe inexistante' => [['classe_id' => 999999], 'classe_id'],
]);

it('does not run extra queries per student (no N+1)', function (): void {
    $compter = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(route('api.etudiants.index', ['per_page' => 50]))->assertOk();

        return count(DB::getQueryLog());
    };

    Etudiant::factory()->count(2)->create();
    $avec2 = $compter();

    Etudiant::factory()->count(20)->create();
    $avec22 = $compter();

    expect($avec22)->toBe($avec2);
});

// ---------------------------------------------------------------- Détail

it('shows a student with class and notes count', function (): void {
    $etudiant = Etudiant::factory()->create();
    Note::factory()->count(2)->for($etudiant)->create();

    $this->getJson(route('api.etudiants.show', $etudiant))
        ->assertOk()
        ->assertJsonPath('data.id', $etudiant->id)
        ->assertJsonPath('data.email', $etudiant->email)
        ->assertJsonPath('data.classe.id', $etudiant->classe_id)
        ->assertJsonPath('data.notes_count', 2);
});

it('returns 404 for an unknown or malformed student id without internal details', function (string $id): void {
    $this->getJson("/api/etudiants/{$id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Ressource introuvable.']);
})->with(['999999', 'abc']);

// ---------------------------------------------------------------- Création

it('creates a student', function (): void {
    $donnees = donneesEtudiantValides();

    $this->postJson(route('api.etudiants.store'), $donnees)
        ->assertCreated()
        ->assertJsonPath('data.nom', 'Ben Ali')
        ->assertJsonPath('data.classe.id', $donnees['classe_id']);

    $this->assertDatabaseHas('etudiants', ['email' => 'sami.benali@etudiant.exemple.tn', 'classe_id' => $donnees['classe_id']]);
});

// Comportement changé volontairement (provisionnement automatique) : la création d'une fiche crée UN compte
// étudiant lié, sans aucun autre rôle, à l'adresse normalisée.
it('normalises the e-mail to lower case and provisions exactly one linked student account', function (): void {
    $utilisateurs = User::query()->count();

    $this->postJson(route('api.etudiants.store'), donneesEtudiantValides(['email' => '  Sami.BenAli@Etudiant.Exemple.TN ']))
        ->assertCreated()
        ->assertJsonPath('data.email', 'sami.benali@etudiant.exemple.tn');

    $compte = User::query()->where('email', 'sami.benali@etudiant.exemple.tn')->firstOrFail();
    expect(User::query()->count())->toBe($utilisateurs + 1)
        ->and($compte->roles())->toBe([Role::Etudiant])
        ->and(Etudiant::query()->where('email', 'sami.benali@etudiant.exemple.tn')->value('user_id'))->toBe($compte->id);
});

it('rejects invalid student data', function (array $surcharge, string $champ): void {
    $avant = Etudiant::query()->count();

    $this->postJson(route('api.etudiants.store'), donneesEtudiantValides($surcharge))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);

    expect(Etudiant::query()->count())->toBe($avant);
})->with([
    'nom vide' => [['nom' => ''], 'nom'],
    'nom espaces' => [['nom' => '   '], 'nom'],
    'prénom absent' => [['prenom' => null], 'prenom'],
    'email invalide' => [['email' => 'abc'], 'email'],
    'email absent' => [['email' => null], 'email'],
    'email trop long' => [['email' => str_repeat('a', 250).'@x.tn'], 'email'],
    'classe absente' => [['classe_id' => null], 'classe_id'],
    'classe inexistante' => [['classe_id' => 999999], 'classe_id'],
    'classe non numérique' => [['classe_id' => 'abc'], 'classe_id'],
    'rôle fourni' => [['role' => 'admin'], 'role'],
    'user_id fourni' => [['user_id' => 1], 'user_id'],
    'id fourni' => [['id' => 5], 'id'],
]);

it('accepts an e-mail of exactly 254 characters on create and update, and refuses 255', function (): void {
    $limite = str_repeat('a', 249).'@x.tn'; // 254 caractères
    $etudiant = Etudiant::factory()->create();

    expect(mb_strlen($limite))->toBe(254);

    $this->postJson(route('api.etudiants.store'), donneesEtudiantValides(['email' => $limite]))->assertCreated();

    $this->patchJson(route('api.etudiants.update', $etudiant), ['email' => 'a'.$limite])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->putJson(route('api.etudiants.update', $etudiant), donneesEtudiantValides(['email' => 'a'.$limite]))->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('rejects an inactive class', function (): void {
    $inactive = Classe::factory()->inactive()->create();

    $this->postJson(route('api.etudiants.store'), donneesEtudiantValides(['classe_id' => $inactive->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('classe_id');
});

it('rejects duplicate e-mails regardless of case', function (string $email): void {
    Etudiant::factory()->create(['email' => 'doublon@exemple.tn']);

    $this->postJson(route('api.etudiants.store'), donneesEtudiantValides(['email' => $email]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(Etudiant::query()->where('email', 'ilike', 'doublon@exemple.tn')->count())->toBe(1);
})->with(['doublon@exemple.tn', 'DOUBLON@Exemple.TN']);

// ---------------------------------------------------------------- Modification

it('updates a student with PUT', function (): void {
    $etudiant = Etudiant::factory()->create();
    $donnees = donneesEtudiantValides(['nom' => 'Nouveau', 'email' => 'nouveau@exemple.tn']);

    $this->putJson(route('api.etudiants.update', $etudiant), $donnees)
        ->assertOk()
        ->assertJsonPath('data.nom', 'Nouveau');

    $this->assertDatabaseHas('etudiants', ['id' => $etudiant->id, 'email' => 'nouveau@exemple.tn', 'classe_id' => $donnees['classe_id']]);
});

it('requires every field with PUT', function (): void {
    $etudiant = Etudiant::factory()->create();

    $this->putJson(route('api.etudiants.update', $etudiant), ['nom' => 'Seul'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['prenom', 'email', 'classe_id']);
});

it('updates only the provided fields with PATCH', function (): void {
    $etudiant = Etudiant::factory()->create(['nom' => 'Avant']);

    $this->patchJson(route('api.etudiants.update', $etudiant), ['prenom' => 'Apres'])
        ->assertOk()
        ->assertJsonPath('data.prenom', 'Apres')
        ->assertJsonPath('data.nom', 'Avant');

    expect($etudiant->fresh())->nom->toBe('Avant')->email->toBe($etudiant->email);
});

it('lets a student keep their own e-mail but not take another one', function (): void {
    $etudiant = Etudiant::factory()->create(['email' => 'moi@exemple.tn']);
    $autre = Etudiant::factory()->create(['email' => 'autre@exemple.tn']);

    $this->patchJson(route('api.etudiants.update', $etudiant), ['email' => 'MOI@exemple.tn', 'nom' => 'Maj'])
        ->assertOk();

    $this->patchJson(route('api.etudiants.update', $etudiant), ['email' => 'autre@exemple.tn'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect($autre->fresh()->email)->toBe('autre@exemple.tn');
});

it('reassigns a student to another valid class and rejects unknown classes', function (): void {
    $etudiant = Etudiant::factory()->create();
    $cible = Classe::factory()->create();

    $this->patchJson(route('api.etudiants.update', $etudiant), ['classe_id' => $cible->id])
        ->assertOk()
        ->assertJsonPath('data.classe.id', $cible->id);

    $this->patchJson(route('api.etudiants.update', $etudiant), ['classe_id' => 999999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('classe_id');

    expect($etudiant->fresh()->classe_id)->toBe($cible->id);
});

it('keeps the current class even if it has since been deactivated', function (): void {
    $etudiant = Etudiant::factory()->for(Classe::factory()->inactive())->create();

    $this->patchJson(route('api.etudiants.update', $etudiant), ['nom' => 'Nouveau nom'])->assertOk();
    $this->patchJson(route('api.etudiants.update', $etudiant), ['classe_id' => $etudiant->classe_id])->assertOk();
});

it('refuses to modify protected fields on update', function (string $champ, mixed $valeur): void {
    $etudiant = Etudiant::factory()->create();

    $this->patchJson(route('api.etudiants.update', $etudiant), [$champ => $valeur])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);
})->with([['role', 'admin'], ['user_id', 1], ['id', 999]]);

it('returns 404 when updating or deleting an unknown student', function (): void {
    $this->putJson(route('api.etudiants.update', 999999), donneesEtudiantValides())->assertNotFound();
    $this->patchJson(route('api.etudiants.update', 999999), ['nom' => 'X'])->assertNotFound();
    $this->deleteJson(route('api.etudiants.destroy', 999999))->assertNotFound();
});

// ---------------------------------------------------------------- Suppression

it('deletes a student without grades', function (): void {
    $etudiant = Etudiant::factory()->create();
    $autre = Etudiant::factory()->create();

    $this->deleteJson(route('api.etudiants.destroy', $etudiant))->assertNoContent();

    $this->assertDatabaseMissing('etudiants', ['id' => $etudiant->id]);
    $this->assertDatabaseHas('etudiants', ['id' => $autre->id]);
});

it('refuses with 409 to delete a student who has grades and keeps all records', function (): void {
    $etudiant = Etudiant::factory()->create();
    Note::factory()->count(3)->for($etudiant)->create();

    $this->deleteJson(route('api.etudiants.destroy', $etudiant))
        ->assertConflict()
        ->assertJsonStructure(['message']);

    $this->assertDatabaseHas('etudiants', ['id' => $etudiant->id]);
    expect(Note::query()->where('etudiant_id', $etudiant->id)->count())->toBe(3);
});

it('filters students without any grade', function (): void {
    $sansNote = Etudiant::factory()->create();
    Note::factory()->create();

    $this->getJson(route('api.etudiants.index', ['sans_note' => 1]))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $sansNote->id);
    $this->getJson(route('api.etudiants.index'))->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(route('api.etudiants.index', ['sans_note' => 'peut-etre']))->assertUnprocessable()->assertJsonValidationErrors('sans_note');
});
