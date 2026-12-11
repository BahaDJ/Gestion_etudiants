<?php

use App\Enums\Role;
use App\Enums\StatutChoixOption;
use App\Models\AffectationEnseignant;
use App\Models\ChoixOption;
use App\Models\DecisionProgression;
use App\Models\Enseignant;
use App\Models\FeuilleNotes;
use App\Models\GroupeOption;
use App\Models\InscriptionControle;
use App\Models\Programme;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\CompteEnseignantService;
use App\Services\OptionService;
use App\Services\ResultatsAcademiquesService;
use App\Services\RoleService;
use App\Services\SessionControleService;
use Livewire\Livewire;

it('restricts the resit, options and progression pages by role and scope', function (): void {
    $programme = Programme::factory()->create();
    $autre = Programme::factory()->create();
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    app(RoleService::class)->coordonner($coordinateur, $programme);

    $attendus = [
        [User::factory()->avecRoles(Role::SuperAdmin)->create(), [403, 403, 403]],
        [User::factory()->avecRoles(Role::AdminAcademique)->create(), [200, 200, 200]],
        [User::factory()->avecRoles(Role::Scolarite)->create(), [200, 200, 200]],
        [User::factory()->avecRoles(Role::Enseignant)->create(), [403, 403, 403]],
        [User::factory()->avecRoles(Role::Etudiant)->create(), [403, 403, 403]],
    ];

    foreach ($attendus as [$user, $codes]) {
        foreach (['controle', 'options', 'progression'] as $i => $page) {
            $this->actingAs($user)->get(route("programmes.{$page}", $programme))->assertStatus($codes[$i]);
        }
    }

    foreach (['controle', 'options', 'progression'] as $page) {
        $this->actingAs($coordinateur)->get(route("programmes.{$page}", $programme))->assertOk();
        $this->actingAs($coordinateur)->get(route("programmes.{$page}", $autre))->assertForbidden();
    }

    $this->actingAs(User::factory()->avecRoles(Role::Etudiant)->create())->get(route('mon-parcours'))->assertOk();
    $this->actingAs(User::factory()->avecRoles(Role::Enseignant)->create())->get(route('mon-parcours'))->assertForbidden();
});

it('drives a resit session and progression from the pages, with motives and role checks', function (): void {
    $s = structureTest();
    notesCompletes($s);
    versionApprouvee($s['programme'], parametresComplets());
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    app(ResultatsAcademiquesService::class)->figer($s['programme'], 'S1');

    Livewire::test('pages::programmes.controle', ['programme' => $s['programme']])
        ->set('semestre', '1')->set('libelle', 'Contrôle S1')
        ->set('inscriptions_debut', today()->subDay()->toDateString())->set('inscriptions_fin', today()->addWeek()->toDateString())
        ->call('creer')->assertHasNoErrors()
        ->call('avancer')->assertHasNoErrors()
        ->assertSee('Éligible')
        ->call('ouvrirInscription', $s['etudiant']->id, $s['C']->id)->call('confirmer')->assertHasErrors('motif')
        ->set('motif', 'Inscription par la scolarité')->call('confirmer')->assertHasNoErrors();
    expect(InscriptionControle::query()->where('statut', 'inscrite')->count())->toBe(1);

    // Un enseignant ne voit pas la page ; un coordinateur la voit sans pouvoir inscrire.
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    app(RoleService::class)->coordonner($coordinateur, $s['programme']);
    $this->actingAs($coordinateur);
    Livewire::test('pages::programmes.controle', ['programme' => $s['programme']])
        ->call('ouvrirInscription', $s['etudiant']->id, $s['A']->id)->set('motif', 'x')->call('confirmer')->assertForbidden();

    // L'étudiant voit sa session de contrôle et son inscription.
    $compte = User::factory()->avecRoles(Role::Etudiant)->create();
    $s['etudiant']->forceFill(['user_id' => $compte->id])->save();
    $this->actingAs($compte);
    Livewire::test('pages::mon-parcours')->assertSee('Contrôle S1')->assertSee('Inscrit(e)');

    // Progression : la scolarité confirme ; une dérogation exige un motif.
    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    Livewire::test('pages::programmes.progression', ['programme' => $s['programme']])
        ->call('ouvrir', $s['etudiant']->id)->set('decision', 'admis')->call('confirmer')->assertHasErrors('motif')
        ->set('motif', 'Décision du jury')->call('confirmer')->assertHasNoErrors();
    expect(DecisionProgression::query()->where('actif', true)->sole()->decision)->toBe('admis');
});

it('lets a student choose an option and the administration validate it from the pages', function (): void {
    $s = structureTest();
    $o1 = UniteEnseignement::factory()->create(['programme_id' => $s['programme']->id, 'code' => 'UEO1', 'semestre' => 1, 'optionnelle' => true]);
    $this->actingAs(User::factory()->admin()->create());
    Livewire::test('pages::programmes.options', ['programme' => $s['programme']])
        ->assertSee('UEO1')
        ->set('semestre', '1')->set('libelle', 'Options S1')->set('nombre_choix', '1')->set('unites', [(string) $o1->id])
        ->call('creer')->assertHasNoErrors();
    $groupe = GroupeOption::query()->sole();
    app(OptionService::class)->changerStatut($groupe, 'ouvert');

    $compte = User::factory()->avecRoles(Role::Etudiant)->create();
    $s['etudiant']->forceFill(['user_id' => $compte->id])->save();
    $this->actingAs($compte);
    Livewire::test('pages::mon-parcours')->call('choisir', $groupe->id, $o1->id)->assertHasNoErrors();
    $choix = ChoixOption::query()->sole();

    // Un autre étudiant ne peut pas retirer ce choix.
    $intrus = User::factory()->avecRoles(Role::Etudiant)->create();
    $this->actingAs($intrus);
    Livewire::test('pages::mon-parcours')->call('retirer', $choix->id)->assertForbidden();

    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    Livewire::test('pages::programmes.options', ['programme' => $s['programme']])->call('valider', $choix->id)->assertHasNoErrors();
    expect($choix->fresh()->statut)->toBe(StatutChoixOption::Valide);

    // Le coordinateur consulte sans décider.
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    app(RoleService::class)->coordonner($coordinateur, $s['programme']);
    $this->actingAs($coordinateur);
    Livewire::test('pages::programmes.options', ['programme' => $s['programme']])->call('ouvrirDecision', $choix->id, 'annuler')
        ->set('motif_decision', 'x')->call('decider')->assertForbidden();
});

it('creates a resit grade sheet from the sheet page only during the exam phase', function (): void {
    $s = structureTest();
    notesCompletes($s);
    versionApprouvee($s['programme'], parametresComplets());
    $this->actingAs(User::factory()->admin()->create());
    app(ResultatsAcademiquesService::class)->figer($s['programme'], 'S1');
    $session = app(SessionControleService::class)->creer($s['programme'], 1, 'Contrôle S1', today()->toDateString(), today()->addDay()->toDateString());
    app(SessionControleService::class)->avancer($session);
    app(SessionControleService::class)->avancer($session->fresh());

    // Seul l'enseignant affecté crée une feuille (même règle qu'en session principale).
    $enseignant = User::factory()->enseignant()->create();
    $fiche = Enseignant::factory()->create();
    app(CompteEnseignantService::class)->lier($fiche, $enseignant);
    AffectationEnseignant::factory()->create(['programme_matiere_id' => $s['C']->id, 'enseignant_id' => $fiche->id, 'date_debut' => today()->subMonth(), 'date_fin' => null]);
    $this->actingAs($enseignant);

    Livewire::test('pages::feuilles.index')->call('ouvrirCreation', $s['C']->id)
        ->assertSee('Contrôle : Contrôle S1')
        ->set('type', 'EXAMEN')->set('libelle', 'Contrôle C')->set('session_controle_id', (string) $session->id)
        ->call('creer')->assertHasNoErrors();
    expect(FeuilleNotes::query()->where('session_controle_id', $session->id)->count())->toBe(1);
});
