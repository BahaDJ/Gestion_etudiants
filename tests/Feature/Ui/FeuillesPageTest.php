<?php

use App\Enums\Role;
use App\Enums\StatutCorrectionNote;
use App\Enums\StatutFeuille;
use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\CorrectionNote;
use App\Models\FeuilleNotes;
use App\Models\JournalAudit;
use App\Models\Note;
use App\Models\SaisieNote;
use App\Models\User;
use App\Services\CompteEtudiantService;
use App\Services\CorrectionNoteService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $c
 */
function feuillePubliee(array $c): FeuilleNotes
{
    $feuille = feuilleSoumise($c);
    test()->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    feuilles()->approuver($feuille);

    return feuilles()->publier($feuille);
}

it('lets a teacher create a sheet, enter a whole class at once and submit it', function (): void {
    $c = contexteFeuille();
    $this->actingAs($c['enseignant']);

    Livewire::test('pages::feuilles.index')
        ->assertSee($c['pm']->matiere->intitule)
        ->call('ouvrirCreation', $c['pm']->id)
        ->set('type', 'DS')->set('libelle', 'DS 1')
        ->call('creer')
        ->assertRedirect();

    $feuille = FeuilleNotes::query()->sole();
    [$a, $b] = $c['etudiants'];

    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->assertSee('Amri')->assertSee('Ben Salah')
        ->set("saisies.{$a->id}.statut", 'note')->set("saisies.{$a->id}.valeur", '25')
        ->call('enregistrer')
        ->assertHasErrors("saisies.{$a->id}.valeur")
        ->set("saisies.{$a->id}.valeur", '14,75')
        ->set("saisies.{$b->id}.statut", 'dispense')
        ->call('enregistrer')->assertHasNoErrors()->assertDispatched('feuille-enregistree')
        ->call('soumettre')->assertHasNoErrors();

    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Soumise)
        ->and(SaisieNote::query()->where('etudiant_id', $a->id)->value('valeur'))->toBe('14.75');
});

it('shows a clear error and keeps the draft when a submission is incomplete', function (): void {
    $c = contexteFeuille();
    $this->actingAs($c['enseignant']);
    $feuille = feuilles()->creer($c['pm'], TypeNote::DS, 'DS 1');

    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->set("saisies.{$c['etudiants'][0]->id}.valeur", '10')
        ->call('soumettre')
        ->assertHasErrors('statut');

    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Brouillon)
        ->and(SaisieNote::query()->count())->toBe(1);
});

it('locks the gradebook for the teacher once submitted and refuses direct actions', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $this->actingAs($c['enseignant']);

    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->assertDontSee('Enregistrer le brouillon')
        ->call('enregistrer')->assertForbidden();

    foreach (['prendreEnRevue', 'approuver', 'publier', 'verrouiller'] as $action) {
        Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->call($action)->assertForbidden();
    }
    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Soumise);
});

it('keeps teachers out of courses they do not teach', function (): void {
    $c = contexteFeuille();
    $autre = contexteFeuille();
    $feuille = feuilleSoumise($autre);
    $this->actingAs($c['enseignant']);

    $this->get(route('feuilles.show', $feuille))->assertForbidden();
    Livewire::test('pages::feuilles.index')->assertDontSee($autre['pm']->matiere->intitule)->call('ouvrirCreation', $autre['pm']->id)->assertForbidden();

    // Une affectation terminée : consultation de l'historique, plus aucune saisie.
    $c['enseignant']->enseignant->affectations()->update(['date_fin' => today()->subDay()]);
    $propre = FeuilleNotes::query()->forceCreate(['programme_matiere_id' => $c['pm']->id, 'type' => 'DS', 'libelle' => 'Ancienne']);
    expect($c['enseignant']->fresh()->can('view', $propre))->toBeTrue()
        ->and($c['enseignant']->fresh()->can('saisir', $propre))->toBeFalse();
});

it('lets a coordinator review and return a sheet of their programme, never approve it', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    $c['pm']->unite->programme->coordinateurs()->attach($coordinateur->id);
    $this->actingAs($coordinateur);

    Livewire::test('pages::feuilles.index')->assertSee(route('feuilles.show', $feuille));
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->call('prendreEnRevue')->assertHasNoErrors()
        ->call('approuver')->assertForbidden();

    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->set('motif', '')->call('renvoyer')->assertHasErrors('motif')
        ->set('motif', 'Notes de TP manquantes.')->call('renvoyer')->assertHasNoErrors();

    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Brouillon);

    // Un autre coordinateur n'a aucun accès.
    $this->actingAs(User::factory()->avecRoles(Role::Coordinateur)->create());
    $this->get(route('feuilles.show', $feuille))->assertForbidden();
});

it('lets the academic administrator approve, publish and lock from the page', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $this->actingAs($c['admin']);

    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->call('prendreEnRevue')
        ->call('approuver')
        ->call('publier')
        ->call('verrouiller')
        ->assertHasNoErrors()
        ->assertSee('Verrouillée');

    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Verrouillee)
        ->and(Note::query()->where('feuille_notes_id', $feuille->id)->count())->toBe(1);
});

it('gives the registrar read-only access to official sheets only, and the super administrator none', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $scolarite = User::factory()->avecRoles(Role::Scolarite)->create();

    // D-GOV-02 : le circuit interne (ici une feuille soumise) n'est pas visible par la scolarité.
    $this->actingAs($scolarite);
    $this->get(route('feuilles.show', $feuille))->assertForbidden();
    Livewire::test('pages::feuilles.index')->assertDontSee(route('feuilles.show', $feuille));

    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    feuilles()->approuver($feuille);
    feuilles()->publier($feuille);
    $this->actingAs($c['enseignant']);
    app(CorrectionNoteService::class)->demander(SaisieNote::query()->where('etudiant_id', $c['etudiants'][0]->id)->sole(), 'note', '14', 'Motif interne confidentiel.');

    // Feuille publiée : notes officielles visibles, sans demande de correction ni journal interne.
    $this->actingAs($scolarite);
    $this->get(route('feuilles.show', $feuille))->assertOk()->assertSee('12,50')
        ->assertDontSee('Approuver')->assertDontSee('Renvoyer')
        ->assertDontSee('Motif interne confidentiel')->assertDontSee('Correction en attente')->assertDontSee('Historique');
    Livewire::test('pages::feuilles.index')->assertSee(route('feuilles.show', $feuille));
    foreach (['prendreEnRevue', 'approuver', 'publier', 'verrouiller', 'enregistrer'] as $action) {
        Livewire::test('pages::feuilles.show', ['feuille' => $feuille->fresh()])->call($action)->assertForbidden();
    }

    $this->actingAs(User::factory()->avecRoles(Role::SuperAdmin)->create());
    $this->get(route('feuilles.index'))->assertForbidden();
    $this->get(route('feuilles.show', $feuille))->assertForbidden();
});

it('refuses guests, students and deactivated accounts', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    auth()->logout();

    $this->get(route('feuilles.show', $feuille))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->etudiant()->create());
    $this->get(route('feuilles.index'))->assertForbidden();
    $this->get(route('feuilles.show', $feuille))->assertForbidden();

    $c['admin']->forceFill(['actif' => false])->save();
    $this->actingAs($c['admin']->fresh())->get(route('feuilles.show', $feuille))->assertRedirect();
    $this->assertGuest();
});

it('shows students only their own published grades', function (): void {
    $c = contexteFeuille();
    [$amri, $benSalah] = $c['etudiants'];
    $compte = User::factory()->etudiant()->create();
    app(CompteEtudiantService::class)->lier($amri, $compte);

    // Un brouillon avec une note de 3 : jamais visible.
    $this->actingAs($c['enseignant']);
    $brouillon = feuilles()->creer($c['pm'], TypeNote::TP, 'TP brouillon');
    feuilles()->enregistrerSaisies($brouillon, [$amri->id => ['statut' => 'note', 'valeur' => '3']]);

    $soumise = feuilleSoumise($c);
    $this->actingAs($compte)->get(route('mes-notes'))->assertOk()->assertSee('Aucune note publiée')->assertDontSee('TP brouillon');

    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($soumise);
    feuilles()->approuver($soumise);
    feuilles()->publier($soumise);

    $this->actingAs($compte)->get(route('mes-notes'))->assertOk()
        ->assertSee('DS 1')->assertSee('12,50')
        ->assertDontSee('TP brouillon')->assertDontSee('3,00')
        ->assertDontSee($benSalah->nom);

    // Les écrans et l'API de gestion restent fermés à l'étudiant.
    $this->get(route('feuilles.index'))->assertForbidden();
    $this->getJson(route('api.etudiants.notes', $amri))->assertForbidden();
});

it('runs a traceable correction after publication', function (): void {
    $c = contexteFeuille();
    $feuille = feuillePubliee($c);
    $saisie = SaisieNote::query()->where('etudiant_id', $c['etudiants'][0]->id)->sole();

    // L'enseignant demande ; la note publiée ne change pas avant la décision.
    $this->actingAs($c['enseignant']);
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->call('ouvrirCorrection', $saisie->id)
        ->set('statut_propose', 'note')->set('valeur_proposee', '13,5')->set('motif_correction', '')
        ->call('demanderCorrection')->assertHasErrors('motif')
        ->set('motif_correction', 'Erreur de report sur la copie.')
        ->call('demanderCorrection')->assertHasNoErrors();

    expect(Note::query()->where('feuille_notes_id', $feuille->id)->value('valeur'))->toBe('12.50');
    $correction = CorrectionNote::query()->sole();

    // L'enseignant ne décide pas ; l'administrateur approuve.
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->call('ouvrirDecision', $correction->id)->assertForbidden();
    $this->actingAs($c['admin']);
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->call('ouvrirDecision', $correction->id)
        ->call('deciderCorrection', true)->assertHasNoErrors();

    $correction->refresh();
    expect($correction->statut)->toBe(StatutCorrectionNote::Approuvee)
        ->and($correction->valeur_avant)->toBe('12.50')
        ->and($correction->valeur_proposee)->toBe('13.50')
        ->and($correction->decidee_par)->toBe($c['admin']->id)
        ->and($saisie->fresh()->valeur)->toBe('13.50')
        ->and(Note::query()->where('feuille_notes_id', $feuille->id)->value('valeur'))->toBe('13.50')
        ->and(JournalAudit::query()->where('action', 'feuille.correction_approuvee')->exists())->toBeTrue();
});

it('turns an absence into a grade, and a grade into an absence, only through corrections', function (): void {
    $c = contexteFeuille();
    $feuille = feuillePubliee($c);
    [$amri, $benSalah] = $c['etudiants'];
    $service = app(CorrectionNoteService::class);
    // D-GOV-01 : l'enseignant demande, l'administrateur décide ; jamais la même personne.
    $demander = function (SaisieNote $saisie, string $statut, ?string $valeur, string $motif) use ($c, $service): CorrectionNote {
        $this->actingAs($c['enseignant']);
        $correction = $service->demander($saisie, $statut, $valeur, $motif);
        $this->actingAs($c['admin']);

        return $correction;
    };

    $absent = SaisieNote::query()->where('etudiant_id', $benSalah->id)->sole();
    $service->decider($demander($absent, 'note', '9', 'Copie retrouvée.'), true);
    expect(Note::query()->where('feuille_notes_id', $feuille->id)->where('etudiant_id', $benSalah->id)->value('valeur'))->toBe('9.00');

    $note = SaisieNote::query()->where('etudiant_id', $amri->id)->sole();
    $rejet = $demander($note, 'absent', null, 'Erreur.');
    expect(fn () => $service->decider($rejet, false, ''))->toThrow(ValidationException::class);
    $service->decider($rejet, false, 'L\'étudiant était présent.');
    expect(Note::query()->where('feuille_notes_id', $feuille->id)->where('etudiant_id', $amri->id)->exists())->toBeTrue();

    $service->decider($demander($note->fresh(), 'absent', null, 'Absence justifiée constatée.'), true);
    expect(Note::query()->where('feuille_notes_id', $feuille->id)->where('etudiant_id', $amri->id)->exists())->toBeFalse()
        ->and(CorrectionNote::query()->count())->toBe(3);

    // Une seule demande en attente par note, et jamais une demande identique à la valeur publiée.
    $service->demander($note->fresh(), 'note', '11', 'Recalcul.');
    expect(fn () => $service->demander($note->fresh(), 'note', '12', 'Autre.'))->toThrow(ValidationException::class, 'déjà en attente')
        ->and(fn () => $service->demander($absent->fresh(), 'note', '9', 'Identique.'))->toThrow(ValidationException::class, 'identique');
});

it('stops teacher correction requests once the sheet is locked', function (): void {
    $c = contexteFeuille();
    $feuille = feuillePubliee($c);
    $this->actingAs($c['admin']);
    feuilles()->verrouiller($feuille);

    expect($c['enseignant']->fresh()->can('demanderCorrection', $feuille->fresh()))->toBeFalse()
        ->and($c['admin']->can('demanderCorrection', $feuille->fresh()))->toBeTrue();
});

it('links each role to the grade sheets from the sidebar and the dashboard', function (): void {
    $c = contexteFeuille();

    $this->actingAs($c['enseignant'])->get(route('dashboard'))->assertOk()->assertSee(route('feuilles.index'))->assertSee('Saisie des notes');
    $this->actingAs($c['admin'])->get(route('profile.edit'))->assertOk()->assertSee('Feuilles de notes');
    $this->actingAs(User::factory()->etudiant()->create())->get(route('dashboard'))->assertOk()->assertSee(route('mes-notes'))->assertDontSee(route('feuilles.index'));
});

it('shows entries of students who left the programme and lets the teacher remove them', function (): void {
    $c = contexteFeuille();
    [$amri, $benSalah] = $c['etudiants'];
    $this->actingAs($c['enseignant']);
    $feuille = feuilles()->creer($c['pm'], TypeNote::DS, 'DS 1');
    feuilles()->enregistrerSaisies($feuille, [$amri->id => ['statut' => 'note', 'valeur' => '10'], $benSalah->id => ['statut' => 'absent', 'valeur' => '']]);
    $benSalah->update(['classe_id' => Classe::factory()->create()->id]);

    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->assertSee('ne suivent plus ce programme')
        ->call('soumettre')->assertHasErrors('statut')
        ->call('retirerHorsEffectif', $benSalah->id)->assertHasNoErrors()
        ->assertDontSee('ne suivent plus ce programme')
        ->call('soumettre')->assertHasNoErrors();

    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Soumise);

    // Un autre compte ne peut pas retirer de saisie.
    $this->actingAs($c['admin']);
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->call('retirerHorsEffectif', $amri->id)->assertForbidden();
});
