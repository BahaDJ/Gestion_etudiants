<?php

use App\Enums\Niveau;
use App\Enums\Role;
use App\Enums\StatutProgramme;
use App\Models\AnneeUniversitaire;
use App\Models\JournalAudit;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\RoleService;
use Livewire\Livewire;

function programmeEditable(StatutProgramme $statut = StatutProgramme::Brouillon): Programme
{
    $programme = Programme::factory()->create(['statut' => $statut, 'niveau' => Niveau::L1]);
    UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'code' => 'UE-A', 'intitule' => 'Unité A', 'semestre' => 1]);

    return $programme;
}

it('creates a draft from the programme list and opens the editor', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::programmes.index')
        ->call('ouvrirCreation')->set('nouveau.niveau', 'L2')
        ->call('creer')->assertHasNoErrors()
        ->assertRedirect(route('programmes.edition', Programme::query()->latest('id')->firstOrFail()));

    expect(Programme::query()->latest('id')->first()->statut)->toBe(StatutProgramme::Brouillon);
});

it('searches programmes and filters them by academic year', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $annee = AnneeUniversitaire::factory()->create();
    Programme::factory()->create(['specialite_id' => Specialite::factory()->create(['intitule' => 'Génie logiciel'])->id, 'annee_universitaire_id' => $annee->id]);
    Programme::factory()->create(['specialite_id' => Specialite::factory()->create(['intitule' => 'Réseaux'])->id]);

    // Le formulaire de création liste toutes les spécialités : on vérifie donc le résultat de la requête.
    $specialites = fn ($page) => $page->instance()->programmes->map(fn ($p) => $p->specialite?->intitule)->all();
    $page = Livewire::test('pages::programmes.index')->set('search', 'logiciel');
    expect($specialites($page))->toBe(['Génie logiciel']);

    $page->set('search', '')->set('filtreAnnee', (string) $annee->id);
    expect($specialites($page))->toBe(['Génie logiciel']);
});

it('edits identity, UE and ECUE from the editor, with errors shown under the fields', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $programme = programmeEditable();
    $unite = $programme->unites()->firstOrFail();
    $matiere = Matiere::factory()->create(['intitule' => 'Analyse numérique']);
    $specialite = Specialite::factory()->create();

    $page = Livewire::test('pages::programmes.edition', ['programme' => $programme])
        ->assertSee('Identité du programme')->assertSee('UE-A')
        ->set('infos.specialite_id', (string) $specialite->id)->call('enregistrerInfos')->assertHasNoErrors()
        ->call('ouvrirUe')->set('ue.code', 'UE-A')->set('ue.intitule', 'Doublon')->call('enregistrerUe')->assertHasErrors(['ue.code'])
        ->set('ue.code', 'UE-B')->set('ue.intitule', 'Unité B')->set('ue.semestre', '2')->set('ue.coefficient', '0')->call('enregistrerUe')->assertHasErrors(['ue.coefficient'])
        ->set('ue.coefficient', '2')->call('enregistrerUe')->assertHasNoErrors()->assertSee('UE-B')
        ->call('ouvrirEcue', $unite->id)->call('enregistrerEcue')->assertHasErrors(['matiere_id'])
        ->set('matiere_id', (string) $matiere->id)->set('ecue.coefficient', '1.5')->call('enregistrerEcue')->assertHasNoErrors()
        ->assertSee('Analyse numérique');

    $ecue = ProgrammeMatiere::query()->where('matiere_id', $matiere->id)->firstOrFail();
    $page->call('ouvrirEcue', $unite->id, $ecue->id)->assertSet('ecue.coefficient', '1.5')
        ->set('ecue.heures_td', '')->set('ecue.code_ecue', 'AN-1')->call('enregistrerEcue')->assertHasNoErrors()
        ->call('demanderRetraitEcue', $ecue->id)->call('retirerEcue');

    expect($programme->fresh()->specialite_id)->toBe($specialite->id)
        ->and($programme->unites()->count())->toBe(2)
        ->and(ProgrammeMatiere::query()->whereKey($ecue->id)->exists())->toBeFalse()
        ->and(JournalAudit::query()->where('cible_id', $programme->id)->where('action', 'programme.ecue_modifiee')->exists())->toBeTrue();
});

it('refuses to act on a UE or ECUE of another programme through a forged identifier', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $programme = programmeEditable();
    $autre = programmeEditable();
    $uniteAutre = $autre->unites()->firstOrFail();
    $ecueAutre = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $uniteAutre->id]);

    Livewire::test('pages::programmes.edition', ['programme' => $programme])->call('ouvrirUe', $uniteAutre->id)->assertNotFound();
    Livewire::test('pages::programmes.edition', ['programme' => $programme])->call('demanderSuppressionUe', $uniteAutre->id)->assertNotFound();
    Livewire::test('pages::programmes.edition', ['programme' => $programme])->call('demanderRetraitEcue', $ecueAutre->id)->assertNotFound();

    expect(ProgrammeMatiere::query()->whereKey($ecueAutre->id)->exists())->toBeTrue();
});

it('shows a locked notice for non-draft programmes and refuses edits with a notification', function (StatutProgramme $statut): void {
    $this->actingAs(User::factory()->admin()->create());
    $programme = programmeEditable($statut);

    Livewire::test('pages::programmes.edition', ['programme' => $programme])
        ->assertSee('Programme non modifiable ici')->assertDontSee('Ajouter une UE')
        ->call('ouvrirUe')->set('ue.code', 'UE-Z')->set('ue.intitule', 'Z')->set('ue.semestre', '1')->call('enregistrerUe')
        ->assertHasNoErrors();

    expect($programme->unites()->count())->toBe(1);
})->with([StatutProgramme::EnRevue, StatutProgramme::Approuve, StatutProgramme::Valide, StatutProgramme::Archive]);

it('keeps coordinators read-only, even on their assigned programmes', function (): void {
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    $programme = programmeEditable();
    app(RoleService::class)->coordonner($coordinateur, $programme);
    $this->actingAs($coordinateur);

    $this->get(route('programmes.show', $programme))->assertOk()->assertDontSee('Éditer le brouillon');
    $this->get(route('programmes.edition', $programme))->assertForbidden();
    $this->get(route('programmes.edition', programmeEditable()))->assertForbidden();
    Livewire::test('pages::programmes.index')->call('ouvrirCreation')->assertForbidden();
});

it('refuses the editor and draft creation to roles without programmes.gerer', function (Role $role): void {
    $this->actingAs(User::factory()->avecRoles($role)->create());
    $programme = programmeEditable();

    $this->get(route('programmes.edition', $programme))->assertForbidden();
    expect($programme->unites()->count())->toBe(1);
})->with([Role::SuperAdmin, Role::Scolarite, Role::Enseignant, Role::Etudiant]);

it('exposes no write endpoint for programme content in the API', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $programme = programmeEditable();

    $this->postJson('/api/programmes', ['niveau' => 'L1'])->assertMethodNotAllowed();
    $this->putJson("/api/programmes/{$programme->id}", ['niveau' => 'L2'])->assertMethodNotAllowed();
    $this->patchJson("/api/programmes/{$programme->id}", ['niveau' => 'L2'])->assertMethodNotAllowed();
    $this->deleteJson("/api/programmes/{$programme->id}")->assertMethodNotAllowed();
});

it('labels editor actions in the programme journal', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $programme = programmeEditable();

    Livewire::test('pages::programmes.edition', ['programme' => $programme])
        ->call('ouvrirUe')->set('ue.code', 'UE-J')->set('ue.intitule', 'Journal')->set('ue.semestre', '2')->call('enregistrerUe');

    Livewire::test('pages::programmes.cycle-vie', ['programme' => $programme])->assertSee('UE ajoutée : UE-J');
});
