<?php

use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\User;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

it('lists classes ordered by code with only the necessary fields', function (): void {
    Classe::factory()->create(['code' => 'B-CLASSE']);
    Classe::factory()->create(['code' => 'A-CLASSE']);
    Classe::factory()->inactive()->create(['code' => 'C-CLASSE']);

    $this->getJson(route('api.classes.index'))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.code', 'A-CLASSE')
        ->assertJsonStructure(['data' => [['id', 'code', 'nom', 'actif', 'programme_id']]])
        ->assertJsonMissingPath('data.0.created_at');

    $this->getJson(route('api.classes.index', ['actif' => 1]))->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(route('api.classes.index', ['actif' => 0]))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(route('api.classes.index', ['actif' => 'peut-etre']))->assertUnprocessable();
});

it('lists teachers without contact data and filters on active ones', function (): void {
    Enseignant::factory()->create(['nom' => 'Zied']);
    Enseignant::factory()->create(['nom' => 'Aouini']);
    Enseignant::factory()->inactive()->create(['nom' => 'Mansour']);

    $this->getJson(route('api.enseignants.index'))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.nom', 'Aouini')
        ->assertJsonStructure(['data' => [['id', 'nom', 'prenom', 'actif']]])
        ->assertJsonMissingPath('data.0.email');

    $this->getJson(route('api.enseignants.index', ['actif' => 1]))->assertOk()->assertJsonCount(2, 'data');
});

it('returns dashboard counters computed from the database', function (): void {
    $classe = Classe::factory()->create(['code' => 'CL-A']);
    Classe::factory()->inactive()->create();
    $etudiants = Etudiant::factory()->count(3)->create(['classe_id' => $classe->id]);
    Matiere::factory()->count(2)->create();
    Programme::factory()->create();
    Programme::factory()->brouillon()->create();
    Note::factory()->count(2)->create(['etudiant_id' => $etudiants[0]->id, 'type' => TypeNote::DS]);
    Note::factory()->create(['etudiant_id' => $etudiants[1]->id, 'type' => TypeNote::TP]);

    $this->getJson(route('api.statistiques'))
        ->assertOk()
        ->assertJsonPath('data.etudiants', 3)
        ->assertJsonPath('data.matieres', 2 + 3) // 2 créées + 1 par note (la fabrique de note crée sa matière)
        ->assertJsonPath('data.programmes.total', 2)
        ->assertJsonPath('data.programmes.valides', 1)
        ->assertJsonPath('data.classes.total', 2)
        ->assertJsonPath('data.classes.actives', 1)
        ->assertJsonPath('data.notes.total', 3)
        ->assertJsonPath('data.notes.par_type.DS', 2)
        ->assertJsonPath('data.notes.par_type.TP', 1)
        ->assertJsonPath('data.notes.par_type.EXAMEN', 0)
        ->assertJsonPath('data.effectif_par_classe.0.code', 'CL-A')
        ->assertJsonPath('data.effectif_par_classe.0.effectif', 3)
        ->assertJsonCount(3, 'data.notes_recentes');
});

it('returns zero counters on an empty database', function (): void {
    $this->getJson(route('api.statistiques'))
        ->assertOk()
        ->assertJsonPath('data.etudiants', 0)
        ->assertJsonPath('data.notes.total', 0)
        ->assertJsonPath('data.notes_recentes', []);
});

it('returns the points needing administrative action with the statistics', function (): void {
    Matiere::factory()->create(['coefficient' => null]);
    Etudiant::factory()->create();
    Programme::factory()->brouillon()->create();

    $this->getJson(route('api.statistiques'))
        ->assertOk()
        ->assertJsonPath('data.a_traiter.matieres_sans_coefficient', 1)
        ->assertJsonPath('data.a_traiter.etudiants_sans_note', 1)
        ->assertJsonPath('data.a_traiter.programmes_brouillon', 1);
});
