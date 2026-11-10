<?php

use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

function donneesMatiereValides(array $surcharge = []): array
{
    return array_merge([
        'intitule' => 'Algorithmique avancée',
        'coefficient' => 2.5,
        'enseignant_id' => Enseignant::factory()->create()->id,
    ], $surcharge);
}

// ---------------------------------------------------------------- Liste

it('lists subjects with pagination and teacher information', function (): void {
    Matiere::factory()->count(20)->create();

    $this->getJson(route('api.matieres.index', ['per_page' => 5]))
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.total', 20)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonStructure(['data' => [['id', 'intitule', 'coefficient', 'enseignant_id', 'enseignant' => ['id', 'nom', 'prenom', 'actif'], 'notes_count', 'created_at', 'updated_at']], 'links', 'meta']);
});

it('serves the requested page', function (): void {
    Matiere::factory()->count(12)->create();

    $this->getJson(route('api.matieres.index', ['per_page' => 5, 'page' => 3]))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 3);
});

it('never exposes teacher contact data or internal fields', function (): void {
    Matiere::factory()->create();

    $this->getJson(route('api.matieres.index'))
        ->assertOk()
        ->assertJsonMissingPath('data.0.enseignant.email')
        ->assertJsonMissingPath('data.0.enseignant.created_at')
        ->assertJsonMissingPath('data.0.enseignant.updated_at')
        ->assertJsonMissingPath('data.0.notes');
});

it('searches by title, teacher surname, first name and full name, ignoring case', function (): void {
    $enseignant = Enseignant::factory()->create(['nom' => 'Zouaoui', 'prenom' => 'Karima']);
    $cible = Matiere::factory()->for($enseignant)->create(['intitule' => 'Thermodynamique']);
    Matiere::factory()->count(3)->create();

    foreach (['thermodyn', 'THERMODYNAMIQUE', 'zouaoui', 'KARIMA', 'karima zouaoui', 'zouaoui karima'] as $terme) {
        $this->getJson(route('api.matieres.index', ['search' => $terme]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cible->id);
    }
});

it('treats LIKE wildcards in the search term literally', function (string $terme): void {
    Matiere::factory()->count(3)->create();

    $this->getJson(route('api.matieres.index', ['search' => $terme]))
        ->assertOk()
        ->assertJsonCount(0, 'data');
})->with(['%', '_']);

it('filters by teacher', function (): void {
    $a = Enseignant::factory()->create();
    $b = Enseignant::factory()->create();
    Matiere::factory()->count(2)->for($a)->create();
    Matiere::factory()->count(3)->for($b)->create();

    $this->getJson(route('api.matieres.index', ['enseignant_id' => $b->id]))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3);
});

it('combines the search and the teacher filter', function (): void {
    $a = Enseignant::factory()->create();
    $b = Enseignant::factory()->create();
    Matiere::factory()->for($a)->create(['intitule' => 'Réseaux A']);
    Matiere::factory()->for($b)->create(['intitule' => 'Réseaux B']);

    $this->getJson(route('api.matieres.index', ['search' => 'réseaux', 'enseignant_id' => $b->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.intitule', 'Réseaux B');
});

it('sorts by title regardless of case, in both directions', function (): void {
    foreach (['Chimie', 'algebre', 'Biologie'] as $intitule) {
        Matiere::factory()->create(['intitule' => $intitule]);
    }

    $this->getJson(route('api.matieres.index', ['sort_by' => 'intitule', 'sort_dir' => 'asc']))
        ->assertJsonPath('data.*.intitule', ['algebre', 'Biologie', 'Chimie']);

    $this->getJson(route('api.matieres.index', ['sort_by' => 'intitule', 'sort_dir' => 'desc']))
        ->assertJsonPath('data.*.intitule', ['Chimie', 'Biologie', 'algebre']);
});

it('sorts by title ascending when no sort is requested', function (): void {
    foreach (['Chimie', 'algebre', 'Biologie'] as $intitule) {
        Matiere::factory()->create(['intitule' => $intitule]);
    }

    $this->getJson(route('api.matieres.index'))
        ->assertJsonPath('data.*.intitule', ['algebre', 'Biologie', 'Chimie']);
});

it('sorts by coefficient', function (): void {
    foreach ([1, 3, 2] as $coefficient) {
        Matiere::factory()->create(['coefficient' => $coefficient]);
    }

    $croissant = $this->getJson(route('api.matieres.index', ['sort_by' => 'coefficient', 'sort_dir' => 'asc']))->json('data.*.coefficient');
    $decroissant = $this->getJson(route('api.matieres.index', ['sort_by' => 'coefficient', 'sort_dir' => 'desc']))->json('data.*.coefficient');

    expect($croissant)->toEqual([1, 2, 3])
        ->and($decroissant)->toEqual([3, 2, 1]);
});

it('rejects invalid sort, direction, pagination, search and teacher filter', function (array $query, string $champ): void {
    $this->getJson(route('api.matieres.index', $query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);
})->with([
    'tri non autorisé (injection)' => [['sort_by' => 'password; drop table matieres'], 'sort_by'],
    'tri sur une colonne interne' => [['sort_by' => 'updated_at'], 'sort_by'],
    'sens invalide' => [['sort_dir' => 'sideways'], 'sort_dir'],
    'per_page trop grand' => [['per_page' => 1000], 'per_page'],
    'per_page nul' => [['per_page' => 0], 'per_page'],
    'per_page non numérique' => [['per_page' => 'abc'], 'per_page'],
    'page nulle' => [['page' => 0], 'page'],
    'recherche trop longue' => [['search' => str_repeat('a', 101)], 'search'],
    'enseignant inexistant' => [['enseignant_id' => 999999], 'enseignant_id'],
    'enseignant non numérique' => [['enseignant_id' => 'abc'], 'enseignant_id'],
]);

it('does not run extra queries per subject (no N+1)', function (): void {
    $compter = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(route('api.matieres.index', ['per_page' => 50, 'search' => 'a']))->assertOk();

        return count(DB::getQueryLog());
    };

    Matiere::factory()->count(2)->create();
    $avec2 = $compter();

    Matiere::factory()->count(20)->create();
    $avec22 = $compter();

    expect($avec22)->toBe($avec2);
});

// ---------------------------------------------------------------- Détail

it('shows a subject with its teacher and notes count', function (): void {
    $matiere = Matiere::factory()->create(['coefficient' => 2.5]);
    Note::factory()->count(2)->for($matiere)->create();

    $this->getJson(route('api.matieres.show', $matiere))
        ->assertOk()
        ->assertJsonPath('data.id', $matiere->id)
        ->assertJsonPath('data.intitule', $matiere->intitule)
        ->assertJsonPath('data.coefficient', 2.5)
        ->assertJsonPath('data.enseignant.id', $matiere->enseignant_id)
        ->assertJsonPath('data.notes_count', 2)
        ->assertJsonMissingPath('data.notes');
});

it('returns 404 for an unknown or malformed subject id without internal details', function (string $id): void {
    $this->getJson("/api/matieres/{$id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Ressource introuvable.']);
})->with(['999999', 'abc', '1;drop']);

// ---------------------------------------------------------------- Création

it('creates a subject', function (): void {
    $donnees = donneesMatiereValides();

    $this->postJson(route('api.matieres.store'), $donnees)
        ->assertCreated()
        ->assertJsonPath('data.intitule', 'Algorithmique avancée')
        ->assertJsonPath('data.coefficient', 2.5)
        ->assertJsonPath('data.enseignant.id', $donnees['enseignant_id'])
        ->assertJsonPath('data.notes_count', 0);

    $this->assertDatabaseHas('matieres', ['intitule' => 'Algorithmique avancée', 'enseignant_id' => $donnees['enseignant_id']]);
});

it('accepts boundary coefficients and numeric strings', function (mixed $coefficient): void {
    $this->postJson(route('api.matieres.store'), donneesMatiereValides(['coefficient' => $coefficient]))
        ->assertCreated();
})->with([0.01, 99.99, 1, '2', '1.5']);

it('normalises whitespace in the title', function (): void {
    $this->postJson(route('api.matieres.store'), donneesMatiereValides(['intitule' => "  Réseaux   et\tsystèmes  "]))
        ->assertCreated()
        ->assertJsonPath('data.intitule', 'Réseaux et systèmes');

    $this->assertDatabaseHas('matieres', ['intitule' => 'Réseaux et systèmes']);
});

it('accepts a title of exactly 150 characters and refuses 151', function (): void {
    $this->postJson(route('api.matieres.store'), donneesMatiereValides(['intitule' => str_repeat('a', 150)]))->assertCreated();

    $this->postJson(route('api.matieres.store'), donneesMatiereValides(['intitule' => str_repeat('b', 151)]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('intitule');
});

it('rejects invalid subject data', function (array $surcharge, string $champ): void {
    $avant = Matiere::query()->count();

    $this->postJson(route('api.matieres.store'), donneesMatiereValides($surcharge))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);

    expect(Matiere::query()->count())->toBe($avant);
})->with([
    'intitulé absent' => [['intitule' => null], 'intitule'],
    'intitulé vide' => [['intitule' => ''], 'intitule'],
    'intitulé espaces' => [['intitule' => '   '], 'intitule'],
    'intitulé espaces insécables' => [['intitule' => "\u{00A0}\u{00A0}"], 'intitule'],
    'intitulé trop long' => [['intitule' => str_repeat('a', 151)], 'intitule'],
    'intitulé non textuel' => [['intitule' => ['x']], 'intitule'],
    'coefficient absent' => [['coefficient' => null], 'coefficient'],
    'coefficient non numérique' => [['coefficient' => 'abc'], 'coefficient'],
    'coefficient nul' => [['coefficient' => 0], 'coefficient'],
    'coefficient nul (texte)' => [['coefficient' => '0.00'], 'coefficient'],
    'coefficient négatif' => [['coefficient' => -1], 'coefficient'],
    'coefficient négatif décimal' => [['coefficient' => '-0.5'], 'coefficient'],
    'coefficient trop grand' => [['coefficient' => 100], 'coefficient'],
    'coefficient à 3 décimales' => [['coefficient' => 1.234], 'coefficient'],
    'coefficient notation scientifique' => [['coefficient' => '1e1'], 'coefficient'],
    'coefficient tableau' => [['coefficient' => [2]], 'coefficient'],
    'enseignant absent' => [['enseignant_id' => null], 'enseignant_id'],
    'enseignant non numérique' => [['enseignant_id' => 'abc'], 'enseignant_id'],
    'enseignant inexistant' => [['enseignant_id' => 999999], 'enseignant_id'],
    'id fourni' => [['id' => 5], 'id'],
    'created_at fourni' => [['created_at' => '2020-01-01 00:00:00'], 'created_at'],
    'updated_at fourni' => [['updated_at' => '2020-01-01 00:00:00'], 'updated_at'],
    'notes_count fourni' => [['notes_count' => 3], 'notes_count'],
    'enseignant (objet) fourni' => [['enseignant' => ['id' => 1]], 'enseignant'],
]);

it('rejects an inactive teacher on creation', function (): void {
    $inactif = Enseignant::factory()->inactive()->create();

    $this->postJson(route('api.matieres.store'), donneesMatiereValides(['enseignant_id' => $inactif->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enseignant_id');
});

it('rejects duplicate titles regardless of case and spacing', function (string $intitule): void {
    Matiere::factory()->create(['intitule' => 'Algèbre linéaire']);

    $this->postJson(route('api.matieres.store'), donneesMatiereValides(['intitule' => $intitule]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('intitule');

    expect(Matiere::query()->whereRaw('lower(intitule) = ?', ['algèbre linéaire'])->count())->toBe(1);
})->with(['Algèbre linéaire', 'algèbre linéaire', 'ALGÈBRE LINÉAIRE', '  Algèbre   linéaire  ']);

it('ignores unknown fields instead of storing them', function (): void {
    $this->postJson(route('api.matieres.store'), donneesMatiereValides(['inconnu' => 'x', 'role' => 'admin']))
        ->assertCreated()
        ->assertJsonMissingPath('data.inconnu')
        ->assertJsonMissingPath('data.role');
});

// ---------------------------------------------------------------- Modification

it('updates a subject with PUT', function (): void {
    $matiere = Matiere::factory()->create();
    $donnees = donneesMatiereValides(['intitule' => 'Nouvel intitulé', 'coefficient' => 4]);

    $this->putJson(route('api.matieres.update', $matiere), $donnees)
        ->assertOk()
        ->assertJsonPath('data.intitule', 'Nouvel intitulé')
        ->assertJsonPath('data.coefficient', 4)
        ->assertJsonPath('data.enseignant.id', $donnees['enseignant_id']);

    $this->assertDatabaseHas('matieres', ['id' => $matiere->id, 'intitule' => 'Nouvel intitulé', 'enseignant_id' => $donnees['enseignant_id']]);
});

it('requires every field with PUT', function (): void {
    $matiere = Matiere::factory()->create();

    $this->putJson(route('api.matieres.update', $matiere), ['intitule' => 'Seul'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['coefficient', 'enseignant_id']);
});

it('updates only the provided fields with PATCH and never nulls the others', function (): void {
    $matiere = Matiere::factory()->create(['intitule' => 'Avant', 'coefficient' => 2]);

    $this->patchJson(route('api.matieres.update', $matiere), ['coefficient' => 3.5])
        ->assertOk()
        ->assertJsonPath('data.coefficient', 3.5)
        ->assertJsonPath('data.intitule', 'Avant');

    expect($matiere->fresh())
        ->intitule->toBe('Avant')
        ->enseignant_id->toBe($matiere->enseignant_id);
});

it('lets a subject keep its own title (even re-cased) but not take another one', function (): void {
    $matiere = Matiere::factory()->create(['intitule' => 'Mon intitulé']);
    Matiere::factory()->create(['intitule' => 'Intitulé pris']);

    $this->patchJson(route('api.matieres.update', $matiere), ['intitule' => 'MON INTITULÉ'])->assertOk();
    $this->putJson(route('api.matieres.update', $matiere), donneesMatiereValides(['intitule' => 'MON INTITULÉ']))->assertOk();

    $this->patchJson(route('api.matieres.update', $matiere), ['intitule' => 'intitulé PRIS'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('intitule');

    expect($matiere->fresh()->intitule)->toBe('MON INTITULÉ');
});

it('reassigns a subject to another active teacher and rejects unknown or inactive ones', function (): void {
    $matiere = Matiere::factory()->create();
    $cible = Enseignant::factory()->create();

    $this->patchJson(route('api.matieres.update', $matiere), ['enseignant_id' => $cible->id])
        ->assertOk()
        ->assertJsonPath('data.enseignant.id', $cible->id);

    $this->patchJson(route('api.matieres.update', $matiere), ['enseignant_id' => 999999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enseignant_id');

    $this->patchJson(route('api.matieres.update', $matiere), ['enseignant_id' => Enseignant::factory()->inactive()->create()->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enseignant_id');

    expect($matiere->fresh()->enseignant_id)->toBe($cible->id);
});

it('keeps the current teacher even if they have since been deactivated', function (): void {
    $matiere = Matiere::factory()->for(Enseignant::factory()->inactive())->create();

    $this->patchJson(route('api.matieres.update', $matiere), ['coefficient' => 3])->assertOk();
    $this->patchJson(route('api.matieres.update', $matiere), ['enseignant_id' => $matiere->enseignant_id])->assertOk();
});

it('refuses to modify protected fields on update', function (string $champ, mixed $valeur): void {
    $matiere = Matiere::factory()->create();

    $this->patchJson(route('api.matieres.update', $matiere), ['coefficient' => 2, $champ => $valeur])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);

    $this->putJson(route('api.matieres.update', $matiere), donneesMatiereValides([$champ => $valeur]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);
})->with([['id', 999], ['created_at', '2020-01-01 00:00:00'], ['updated_at', '2020-01-01 00:00:00'], ['notes_count', 5]]);

it('rejects invalid partial update payloads and leaves the subject untouched', function (array $payload, string $champ): void {
    $matiere = Matiere::factory()->create(['intitule' => 'Intact', 'coefficient' => 2]);
    $avant = $matiere->fresh()->toArray();

    $this->patchJson(route('api.matieres.update', $matiere), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);

    expect($matiere->fresh()->toArray())->toBe($avant);
})->with([
    'corps vide' => [[], 'payload'],
    'uniquement des champs inconnus' => [['inconnu' => 'x'], 'payload'],
    'intitulé nul' => [['intitule' => null], 'intitule'],
    'intitulé espaces' => [['intitule' => '   '], 'intitule'],
    'coefficient nul (null)' => [['coefficient' => null], 'coefficient'],
    'coefficient zéro' => [['coefficient' => 0], 'coefficient'],
    'coefficient négatif' => [['coefficient' => -2], 'coefficient'],
    'enseignant nul (null)' => [['enseignant_id' => null], 'enseignant_id'],
    'enseignant non numérique' => [['enseignant_id' => 'x'], 'enseignant_id'],
]);

it('returns 404 when updating or deleting an unknown subject', function (): void {
    $this->putJson(route('api.matieres.update', 999999), donneesMatiereValides())->assertNotFound();
    $this->patchJson(route('api.matieres.update', 999999), ['coefficient' => 2])->assertNotFound();
    $this->deleteJson(route('api.matieres.destroy', 999999))->assertNotFound();
});

// ---------------------------------------------------------------- Suppression

it('deletes a subject without grades', function (): void {
    $matiere = Matiere::factory()->create();
    $autre = Matiere::factory()->create();

    $this->deleteJson(route('api.matieres.destroy', $matiere))->assertNoContent();

    $this->assertDatabaseMissing('matieres', ['id' => $matiere->id]);
    $this->assertDatabaseHas('matieres', ['id' => $autre->id]);
});

it('refuses with 409 to delete a subject that has grades and keeps all records', function (): void {
    $matiere = Matiere::factory()->create();
    Note::factory()->count(3)->for($matiere)->create();

    $this->deleteJson(route('api.matieres.destroy', $matiere))
        ->assertConflict()
        ->assertJsonStructure(['message']);

    $this->assertDatabaseHas('matieres', ['id' => $matiere->id]);
    expect(Note::query()->where('matiere_id', $matiere->id)->count())->toBe(3);
});
