<?php

use App\Enums\StatutInscription;
use App\Enums\StatutProgramme;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\Programme;
use App\Models\UniteEnseignement;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(['name' => 'Scolarité']));
});

it('registers a student from the profile and shows the history', function (): void {
    $annee = AnneeUniversitaire::factory()->create();
    $etudiant = Etudiant::factory()->create();

    Livewire::test('pages::etudiants.inscriptions', ['etudiant' => $etudiant])
        ->assertSee('Aucune inscription')
        ->call('ouvrirInscription')
        ->set('annee_universitaire_id', (string) $annee->id)
        ->set('motif', 'Rentrée')
        ->call('inscrire')
        ->assertHasNoErrors()
        ->assertDispatched('inscription-modifiee')
        ->assertSee($annee->libelle)
        ->assertSee('Active');

    expect($etudiant->inscriptionActive()->value('classe_id'))->toBe($etudiant->classe_id);
});

it('shows service errors on the registration form', function (): void {
    $programme = Programme::factory()->create();
    $etudiant = Etudiant::factory()->create(['classe_id' => Classe::factory()->create(['programme_id' => $programme->id])->id]);
    $autreAnnee = AnneeUniversitaire::factory()->create();

    Livewire::test('pages::etudiants.inscriptions', ['etudiant' => $etudiant])
        ->call('ouvrirInscription')
        ->set('annee_universitaire_id', (string) $autreAnnee->id)
        ->call('inscrire')
        ->assertHasErrors(['classe_id']);
});

it('closes only registrations of the displayed student', function (): void {
    $etudiant = Etudiant::factory()->create();
    $mienne = Inscription::factory()->create(['etudiant_id' => $etudiant->id, 'classe_id' => $etudiant->classe_id]);
    $autre = Inscription::factory()->create();

    Livewire::test('pages::etudiants.inscriptions', ['etudiant' => $etudiant])->call('preparerCloture', $autre->id)->assertNotFound();

    Livewire::test('pages::etudiants.inscriptions', ['etudiant' => $etudiant])->call('preparerCloture', $mienne->id)->set('statut', 'terminee')->call('cloturer')->assertHasNoErrors();

    expect($mienne->refresh()->statut)->toBe(StatutInscription::Terminee)
        ->and($autre->refresh()->statut)->toBe(StatutInscription::Active);
});

it('embeds the history in the student profile', function (): void {
    $etudiant = Etudiant::factory()->create();

    $this->get(route('etudiants.show', $etudiant))->assertOk()->assertSee('Inscriptions');
});

it('drives the programme lifecycle and shows the journal', function (): void {
    $programme = Programme::factory()->create(['statut' => StatutProgramme::Brouillon]);
    UniteEnseignement::factory()->create(['programme_id' => $programme->id]);

    Livewire::test('pages::programmes.cycle-vie', ['programme' => $programme])
        ->assertSee('Valider directement')
        ->call('demanderTransition', 'en_revue')
        ->call('appliquerTransition')
        ->assertHasNoErrors()
        ->assertDispatched('programme-modifie')
        ->assertSee('Brouillon → En revue')
        ->assertSee('Scolarité')
        ->call('demanderTransition', 'a_corriger')
        ->call('appliquerTransition')
        ->assertHasErrors(['motif']);

    expect($programme->refresh()->statut)->toBe(StatutProgramme::EnRevue);
});

it('refuses an impossible transition requested from the browser', function (): void {
    $programme = Programme::factory()->create(['statut' => StatutProgramme::Brouillon]);

    Livewire::test('pages::programmes.cycle-vie', ['programme' => $programme])
        ->call('demanderTransition', 'archive')
        ->call('appliquerTransition')
        ->assertHasErrors(['statut']);

    expect($programme->refresh()->statut)->toBe(StatutProgramme::Brouillon);
});

it('duplicates a programme and opens the copy', function (): void {
    $programme = Programme::factory()->create();
    UniteEnseignement::factory()->create(['programme_id' => $programme->id]);
    $annee = AnneeUniversitaire::factory()->create();

    Livewire::test('pages::programmes.cycle-vie', ['programme' => $programme])
        ->set('annee_universitaire_id', (string) $annee->id)
        ->call('dupliquer')
        ->assertHasNoErrors()
        ->assertRedirect(route('programmes.show', Programme::query()->where('programme_source_id', $programme->id)->firstOrFail()));
});

it('forbids the workflow components to non-administrators', function (): void {
    $this->actingAs(User::factory()->enseignant()->create());

    Livewire::test('pages::programmes.cycle-vie', ['programme' => Programme::factory()->create()])->assertForbidden();
    Livewire::test('pages::etudiants.inscriptions', ['etudiant' => Etudiant::factory()->create()])->assertForbidden();
});
