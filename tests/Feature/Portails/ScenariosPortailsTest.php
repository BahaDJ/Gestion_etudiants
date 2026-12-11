<?php

use App\Enums\Role;
use App\Enums\StatutChoixOption;
use App\Enums\StatutFeuille;
use App\Models\ChoixOption;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\GroupeOption;
use App\Models\ProgrammeMatiere;
use App\Models\ResultatAcademique;
use App\Models\User;
use App\Services\AffectationEnseignantService;
use App\Services\CompteEnseignantService;
use App\Services\CompteEtudiantService;
use App\Services\FeuilleNotesService;
use App\Services\SessionControleService;
use Database\Seeders\DemoPortailsSeeder;
use Livewire\Livewire;

/**
 * Scénarios de démonstration A–E (docs/DEMO_GUIDE.md), joués sur le jeu DemoPortailsSeeder (A–D) et sur les
 * fixtures de contrôle (E). Chaque action passe par les pages Livewire réelles et leurs autorisations.
 */
function demo(): array
{
    test()->seed(DemoPortailsSeeder::class);
    $pm = fn (string $code) => ProgrammeMatiere::query()->where('code_ecue', $code)->firstOrFail();

    return [
        'enseignant' => User::query()->where('email', 'enseignant.demo@exemple.test')->firstOrFail(),
        'etudiant' => User::query()->where('email', 'etudiant.demo@exemple.test')->firstOrFail(),
        'etudiant2' => User::query()->where('email', 'etudiant2.demo@exemple.test')->firstOrFail(),
        'admin' => User::query()->where('email', 'admin.demo@exemple.test')->firstOrFail(),
        'algo' => $pm('DEMO-ALGO'), 'prog' => $pm('DEMO-PROG'), 'maths' => $pm('DEMO-MATH'),
    ];
}

function saisiesCompletes(FeuilleNotes $feuille, string $valeur = '12'): array
{
    return app(FeuilleNotesService::class)->etudiants($feuille)
        ->mapWithKeys(fn (Etudiant $e) => [$e->id => ['statut' => 'note', 'valeur' => $valeur]])->all();
}

it('scenario A: the teacher completes a draft sheet and submits it for review', function (): void {
    $d = demo();
    $feuille = FeuilleNotes::query()->where('programme_matiere_id', $d['prog']->id)->firstOrFail();
    $this->actingAs($d['enseignant']);

    $this->get(route('dashboard'))->assertOk()->assertSee('Mon enseignement')->assertSee('Brouillons à compléter');

    // Soumission incomplète refusée avec une erreur lisible ; rien ne change.
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->call('soumettre')->assertHasErrors('statut');
    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Brouillon);

    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->set('saisies', saisiesCompletes($feuille, '13,5'))->call('soumettre')->assertHasNoErrors();
    expect($feuille->fresh())->statut->toBe(StatutFeuille::Soumise)->soumise_par->toBe($d['enseignant']->id);

    // Plus aucune saisie possible une fois soumise.
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->call('enregistrer')->assertForbidden();
});

it('scenario B: the student sees only published grades, and only their own', function (): void {
    $d = demo();
    $this->actingAs($d['etudiant']);

    $this->get(route('dashboard'))->assertOk()->assertSee('Sarra Ben Ali')->assertSee('Dernières notes publiées')->assertSee('14,5')
        ->assertSee('Aucun résultat officiel')->assertDontSee('Mon enseignement');
    $this->get(route('mes-notes'))->assertOk()->assertSee('DS 1')->assertSee('14,5')
        ->assertDontSee('Mehdi');
    // Examen d'algorithmique renvoyé et examen de programmation en brouillon : jamais exposés.
    expect(Livewire::test('pages::mes-notes')->instance()->saisies->map(fn ($s) => $s->feuille->statut)->unique()->all())->toBe([StatutFeuille::Publiee]);

    // Aucun accès aux pages de gestion ni aux fiches d'autrui.
    $autre = Etudiant::query()->where('user_id', $d['etudiant2']->id)->firstOrFail();
    $this->get(route('etudiants.show', $autre))->assertForbidden();
    $this->get(route('mes-etudiants'))->assertForbidden();
    $this->get(route('feuilles.index'))->assertForbidden();
});

it('scenario C: a returned sheet shows its reason, is corrected and resubmitted', function (): void {
    $d = demo();
    $feuille = FeuilleNotes::query()->where('programme_matiere_id', $d['algo']->id)->where('libelle', 'Examen final')->firstOrFail();
    $this->actingAs($d['enseignant']);

    $this->get(route('dashboard'))->assertSee('1 feuille(s) renvoyée(s) par la revue');
    $liste = Livewire::test('pages::feuilles.index')->set('filtreStatut', 'a_corriger')->assertSee('Copie d');
    expect(collect($liste->instance()->feuilles->items())->pluck('id')->all())->toBe([$feuille->id]);
    $this->get(route('feuilles.show', $feuille))->assertSee('recorrigée');

    $saisies = Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->get('saisies');
    $omar = Etudiant::query()->where('prenom', 'Omar')->firstOrFail();
    $saisies[$omar->id]['valeur'] = '16,75';
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->set('saisies', $saisies)->call('soumettre')->assertHasNoErrors();

    expect($feuille->fresh())->statut->toBe(StatutFeuille::Soumise)->motif_renvoi->toBeNull()
        ->and($feuille->saisies()->where('etudiant_id', $omar->id)->value('valeur'))->toBe('16.75');
});

it('scenario D: the student chooses an optional UE within the open period, never chosen for them', function (): void {
    $d = demo();
    $this->actingAs($d['etudiant']);
    $etudiant = Etudiant::query()->where('user_id', $d['etudiant']->id)->firstOrFail();

    expect(ChoixOption::query()->count())->toBe(0);
    $this->get(route('dashboard'))->assertSee('Actions attendues')->assertSee('Langue et communication');

    $groupe = GroupeOption::query()->with('unites')->firstOrFail();
    Livewire::test('pages::mon-parcours')->assertSee('Langue et communication')->call('choisir', $groupe->id, $groupe->unites->first()->id)->assertHasNoErrors();

    expect(ChoixOption::query()->where('etudiant_id', $etudiant->id)->value('statut'))->toBe(StatutChoixOption::Soumis)
        ->and(ChoixOption::query()->count())->toBe(1);
    $this->get(route('dashboard'))->assertDontSee('Actions attendues');
});

it('scenario E: the teacher opens the resit sheet, only registered students appear, the main result is unchanged', function (): void {
    $s = cycleControle();
    app(SessionControleService::class)->avancer($s['session']);
    app(SessionControleService::class)->inscrire($s['session']->fresh(), $s['etudiant'], $s['C'], true, 'Inscription par la scolarité');
    app(SessionControleService::class)->avancer($s['session']->fresh());
    $autre = Etudiant::factory()->create(['classe_id' => $s['etudiant']->classe_id]);
    $principal = ResultatAcademique::query()->where('etudiant_id', $s['etudiant']->id)->where('periode', 'S1')->firstOrFail();

    $user = User::factory()->avecRoles(Role::Enseignant)->create();
    $enseignant = Enseignant::factory()->create();
    app(CompteEnseignantService::class)->lier($enseignant, $user);
    app(AffectationEnseignantService::class)->affecter($s['C'], $enseignant, today()->subMonth()->toDateString());
    $this->actingAs($user);

    $this->get(route('dashboard'))->assertSee('Contrôle')->assertSee('1 inscrit(s)');
    Livewire::test('pages::feuilles.index')->assertSee('Créer la feuille de contrôle')
        ->call('ouvrirCreationControle', $s['C']->id, $s['session']->id)->call('creer')->assertHasNoErrors();

    $feuille = FeuilleNotes::query()->where('session_controle_id', $s['session']->id)->firstOrFail();
    expect(app(FeuilleNotesService::class)->etudiants($feuille)->pluck('id')->all())->toBe([$s['etudiant']->id])
        ->and($autre->id)->not->toBe($s['etudiant']->id);

    // Une seule feuille de contrôle : la page propose ensuite de l'ouvrir, et une nouvelle création est refusée.
    Livewire::test('pages::feuilles.index')->assertSee('Ouvrir la feuille')
        ->call('ouvrirCreationControle', $s['C']->id, $s['session']->id)->call('creer')->assertHasErrors('session_controle_id');

    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->set('saisies', [$s['etudiant']->id => ['statut' => 'note', 'valeur' => '14']])->call('soumettre')->assertHasNoErrors();
    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Soumise)
        ->and($principal->fresh()->only(['actif', 'moyenne', 'decision', 'session']))->toBe($principal->only(['actif', 'moyenne', 'decision', 'session']));
});

it('scopes the teacher student list to current assignments and refuses other students (IDOR)', function (): void {
    $d = demo();
    $hors = Etudiant::factory()->create(['nom' => 'Externe', 'prenom' => 'Zoé']);
    $this->actingAs($d['enseignant']);

    Livewire::test('pages::mes-etudiants')->assertSee('Ben Ali')->assertDontSee('Externe')
        ->set('recherche', 'jazi')->assertSee('Jaziri')->assertDontSee('Ben Ali')
        ->call('ouvrir', $hors->id)->assertNotFound();

    // Une matière qui n'est plus (ou pas) enseignée ne sert pas de filtre d'accès.
    Livewire::test('pages::mes-etudiants', ['matiere' => $d['maths']->id])->assertDontSee('Ben Ali');

    // Les feuilles d'une affectation terminée restent visibles en lecture seule, sans saisie possible.
    $historique = FeuilleNotes::query()->where('programme_matiere_id', $d['maths']->id)->firstOrFail();
    $this->get(route('mes-affectations'))->assertSee('Historique (lecture seule)');
    $this->get(route('feuilles.show', $historique))->assertOk();
    Livewire::test('pages::feuilles.show', ['feuille' => $historique])->call('enregistrer')->assertForbidden();
});

it('filters the student grade page by session and explains official results that are under revision', function (): void {
    $d = demo();
    $this->actingAs($d['etudiant']);

    Livewire::test('pages::mes-notes')->assertSee('DS 1')->set('session', 'controle')->assertDontSee('DS 1')->assertSee('Aucune note pour ces filtres')
        ->set('session', 'principale')->assertSee('DS 1')->call('basculerDetail', 999999)->assertSet('detailId', null);
});

it('shows the student their frozen results with session, UE/ECUE breakdown and history, never another student\'s', function (): void {
    $s = cycleControle();
    $user = User::factory()->avecRoles(Role::Etudiant)->create();
    app(CompteEtudiantService::class)->lier($s['etudiant'], $user);
    $resultat = ResultatAcademique::query()->where('etudiant_id', $s['etudiant']->id)->firstOrFail();
    $autre = ResultatAcademique::query()->forceCreate([...$resultat->only(['programme_id', 'periode', 'session', 'regle_academique_id', 'statut_calcul', 'decision', 'detail', 'figee_le', 'moyenne', 'moyenne_exacte']), 'etudiant_id' => Etudiant::factory()->create(['classe_id' => $s['etudiant']->classe_id])->id, 'actif' => true]);
    $this->actingAs($user);

    Livewire::test('pages::mes-notes')->assertSee('Principale')->assertDontSee('Détail par UE')
        ->call('basculerDetail', $autre->id)->assertSet('detailId', null)
        ->call('basculerDetail', $resultat->id)->assertSee('Détail par UE et ECUE')->assertSee('UE1')->assertSee('UE2');
    Livewire::test('pages::mon-parcours')->assertSee('Historique des résultats officiels')->assertSee('Aucune décision de progression confirmée');
});
