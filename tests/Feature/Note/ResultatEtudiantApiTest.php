<?php

use App\Enums\TypeNote;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\User;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

function noteResultat(Etudiant $etudiant, Matiere $matiere, float|int $valeur, TypeNote $type = TypeNote::DS): Note
{
    return Note::factory()->create(['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'valeur' => $valeur, 'type' => $type]);
}

it('computes the coefficient-weighted average, the mention and the status', function (): void {
    $etudiant = Etudiant::factory()->create();
    $a = Matiere::factory()->create(['coefficient' => 3]);
    $b = Matiere::factory()->create(['coefficient' => 1]);
    // A : (14 + 16) / 2 = 15 ; B : 10 ; générale = (15*3 + 10*1) / 4 = 13.75
    noteResultat($etudiant, $a, 14, TypeNote::DS);
    noteResultat($etudiant, $a, 16, TypeNote::EXAMEN);
    noteResultat($etudiant, $b, 10, TypeNote::TP);

    $this->getJson(route('api.etudiants.moyenne', $etudiant))
        ->assertOk()
        ->assertJsonPath('data.moyenne_generale', 13.75)
        ->assertJsonPath('data.mention', 'Assez bien')
        ->assertJsonPath('data.statut', 'Admis')
        ->assertJsonPath('data.mention_officielle', false)
        ->assertJsonPath('data.notes_count', 3)
        ->assertJsonPath('data.etudiant.id', $etudiant->id)
        ->assertJsonCount(2, 'data.matieres')
        ->assertJsonPath('data.avertissements', []);
});

it('returns the subject averages with their grades', function (): void {
    $etudiant = Etudiant::factory()->create();
    $matiere = Matiere::factory()->create(['coefficient' => 2]);
    noteResultat($etudiant, $matiere, 11, TypeNote::DS);
    noteResultat($etudiant, $matiere, 12, TypeNote::EXAMEN);

    $reponse = $this->getJson(route('api.etudiants.moyenne', $etudiant))->assertOk();

    expect($reponse->json('data.matieres.0.moyenne'))->toBe(11.5)
        ->and($reponse->json('data.matieres.0.coefficient'))->toEqual(2.0)
        ->and($reponse->json('data.matieres.0.pris_en_compte'))->toBeTrue()
        ->and($reponse->json('data.matieres.0.notes'))->toHaveCount(2);
});

it('fails the student below 10 with no mention', function (): void {
    $etudiant = Etudiant::factory()->create();
    noteResultat($etudiant, Matiere::factory()->create(['coefficient' => 2]), 9.99);

    $this->getJson(route('api.etudiants.moyenne', $etudiant))
        ->assertOk()->assertJsonPath('data.statut', 'Ajourné')->assertJsonPath('data.mention', null);
});

it('applies the mention thresholds inclusively', function (float|int $valeur, string $mention): void {
    $etudiant = Etudiant::factory()->create();
    noteResultat($etudiant, Matiere::factory()->create(['coefficient' => 1]), $valeur);

    $this->getJson(route('api.etudiants.moyenne', $etudiant))
        ->assertOk()->assertJsonPath('data.mention', $mention)->assertJsonPath('data.statut', 'Admis');
})->with([[10, 'Passable'], [12, 'Assez bien'], [14, 'Bien'], [16, 'Très bien'], [20, 'Très bien']]);

it('returns no average for a student without grades', function (): void {
    $etudiant = Etudiant::factory()->create();

    $this->getJson(route('api.etudiants.moyenne', $etudiant))
        ->assertOk()
        ->assertJsonPath('data.moyenne_generale', null)
        ->assertJsonPath('data.mention', null)
        ->assertJsonPath('data.statut', null)
        ->assertJsonPath('data.matieres', [])
        ->assertJsonCount(1, 'data.avertissements');
});

it('flags subjects without coefficient instead of counting them as zero', function (): void {
    $etudiant = Etudiant::factory()->create();
    noteResultat($etudiant, Matiere::factory()->create(['coefficient' => 2]), 12);
    noteResultat($etudiant, Matiere::factory()->sansDonneesHistoriques()->create(), 4);

    $reponse = $this->getJson(route('api.etudiants.moyenne', $etudiant))->assertOk();

    expect($reponse->json('data.moyenne_generale'))->toEqual(12.0)
        ->and($reponse->json('data.avertissements'))->toHaveCount(1)
        ->and(collect($reponse->json('data.matieres'))->where('pris_en_compte', false))->toHaveCount(1);
});

it('has no average when no graded subject has a coefficient', function (): void {
    $etudiant = Etudiant::factory()->create();
    noteResultat($etudiant, Matiere::factory()->sansDonneesHistoriques()->create(), 15);

    $this->getJson(route('api.etudiants.moyenne', $etudiant))
        ->assertOk()->assertJsonPath('data.moyenne_generale', null)->assertJsonPath('data.statut', null);
});

it('only uses the grades of the requested student', function (): void {
    $etudiant = Etudiant::factory()->create();
    $matiere = Matiere::factory()->create(['coefficient' => 1]);
    noteResultat($etudiant, $matiere, 10);
    noteResultat(Etudiant::factory()->create(), $matiere, 20);

    $this->getJson(route('api.etudiants.moyenne', $etudiant))->assertOk()->assertJsonPath('data.moyenne_generale', 10);
});

it('returns 404 for an unknown student', function (): void {
    $this->getJson('/api/etudiants/999999/moyenne')->assertNotFound();
});
