<?php

use App\Enums\Role;
use App\Enums\StatutCapitalisation;
use App\Enums\StatutChoixOption;
use App\Enums\StatutFeuille;
use App\Enums\TypeNote;
use App\Models\ChoixOption;
use App\Models\Classe;
use App\Models\DecisionProgression;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\InscriptionControle;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ResultatAcademique;
use App\Models\SaisieNote;
use App\Models\SessionControle;
use App\Models\UeCapitalisee;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\CapitalisationService;
use App\Services\FeuilleNotesService;
use App\Services\MoteurResultatsService;
use App\Services\OptionService;
use App\Services\ProgressionService;
use App\Services\ResultatEtudiantService;
use App\Services\ResultatsAcademiquesService;
use App\Services\RoleService;
use App\Services\SessionControleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Régressions de l'audit d'intégration (2026-12-08) : chaque test correspond à un défaut confirmé et corrigé.
 */

/** Session de contrôle en phase d'examens, étudiant inscrit à C. */
function controleEnExamens(): array
{
    $s = cycleControle();
    app(SessionControleService::class)->avancer($s['session']);
    $s['inscription'] = app(SessionControleService::class)->inscrire($s['session']->fresh(), $s['etudiant'], $s['C'], true, 'Inscription par la scolarité');
    app(SessionControleService::class)->avancer($s['session']->fresh());
    $s['session'] = $s['session']->fresh();

    return $s;
}

// ------------------------------------------------------------ Intégrité des notes de contrôle

it('allows a single resit sheet per element and session, in the service and in the database', function (): void {
    $s = controleEnExamens();
    $feuilles = app(FeuilleNotesService::class);
    $feuilles->creer($s['C'], TypeNote::EXAMEN, 'Contrôle C', $s['session']);

    expect(fn () => $feuilles->creer($s['C'], TypeNote::EXAMEN, 'Contrôle C bis', $s['session']))->toThrow(ValidationException::class, 'existe déjà')
        // L'index unique partiel tient même si le service est contourné.
        ->and(sqlState(fn () => FeuilleNotes::query()->forceCreate(['programme_matiere_id' => $s['C']->id, 'type' => 'EXAMEN', 'libelle' => 'Doublon', 'statut' => 'brouillon', 'session_controle_id' => $s['session']->id])))->toBe('23505')
        // Une session qui a quitté la phase d'examens n'accepte plus de feuille (vérifié sous verrou, pas sur le modèle passé).
        ->and(fn () => $feuilles->creer($s['A'], TypeNote::EXAMEN, 'Contrôle A', tap($s['session'], fn () => SessionControle::query()->whereKey($s['session']->id)->update(['statut' => 'cloturee']))))
        ->toThrow(ValidationException::class);
});

it('ignores a published resit grade of a student who is not registered to that resit', function (): void {
    $s = controleEnExamens();
    $intrus = $s['etudiant'];
    InscriptionControle::query()->update(['statut' => 'annulee']);
    // Feuille de contrôle publiée contenant une saisie pour un étudiant sans inscription active (état forcé).
    $feuille = FeuilleNotes::query()->forceCreate(['programme_matiere_id' => $s['C']->id, 'type' => 'EXAMEN', 'libelle' => 'Contrôle C', 'statut' => StatutFeuille::Publiee->value, 'publiee_le' => now(), 'session_controle_id' => $s['session']->id]);
    SaisieNote::query()->forceCreate(['feuille_notes_id' => $feuille->id, 'etudiant_id' => $intrus->id, 'statut' => 'note', 'valeur' => '20']);

    $c = noeud(app(MoteurResultatsService::class)->calculer($intrus, $s['programme'], 'S1', $s['session']->regleAcademique, 'controle'), 'C');
    expect((string) $c->moyenne)->toBe('49/5'); // la note principale, inchangée
});

it('keeps resit grades out of the indicative legacy averages', function (): void {
    $s = controleEnExamens();
    $avant = app(ResultatEtudiantService::class)->pour($s['etudiant']);
    publierControle($s['session'], $s['C'], [$s['etudiant']->id => ['statut' => 'note', 'valeur' => '20']]);

    expect(Note::query()->whereIn('feuille_notes_id', FeuilleNotes::query()->whereNotNull('session_controle_id')->select('id'))->count())->toBe(1)
        ->and(app(ResultatEtudiantService::class)->pour($s['etudiant']))->toBe($avant);
});

it('refuses administrative cancellation once the resit session is closed', function (): void {
    $s = controleEnExamens();
    publierControle($s['session'], $s['C'], [$s['etudiant']->id => ['statut' => 'note', 'valeur' => '12']]);
    $this->actingAs(User::factory()->admin()->create());
    app(SessionControleService::class)->avancer($s['session']->fresh());

    expect(fn () => app(SessionControleService::class)->annuler($s['inscription']->fresh(), true, 'Après clôture'))->toThrow(ValidationException::class, 'clôturée')
        ->and($s['inscription']->fresh()->statut)->toBe(InscriptionControle::INSCRITE);
});

// ------------------------------------------------------------ Résultats périmés

it('flags frozen results when an option choice is validated, and never evaluates progression on stale results', function (): void {
    $s = structureTest();
    notesCompletes($s);
    versionApprouvee($s['programme'], parametresComplets(['compensation' => 'semestre', 'progression' => 'credits_minimum', 'progression_credits_min' => 12, 'credits_compensation' => 'acquis']));
    $this->actingAs(User::factory()->admin()->create());
    foreach (['S1', 'S2', 'ANNEE'] as $p) {
        app(ResultatsAcademiquesService::class)->figer($s['programme'], $p);
    }
    expect(app(ProgressionService::class)->evaluer($s['etudiant'], $s['programme'])['statut'])->toBe(ProgressionService::ADMIS);

    $o = UniteEnseignement::factory()->create(['programme_id' => $s['programme']->id, 'semestre' => 2, 'optionnelle' => true]);
    $groupe = app(OptionService::class)->creerGroupe($s['programme'], 2, 'Options S2', 1, [$o->id]);
    app(OptionService::class)->changerStatut($groupe, 'ouvert');
    app(OptionService::class)->decider(app(OptionService::class)->choisir($groupe->fresh(), $s['etudiant'], $o), true);

    $evaluation = app(ProgressionService::class)->evaluer($s['etudiant'], $s['programme']);
    expect(ResultatAcademique::query()->where('actif', true)->where('a_recalculer', true)->count())->toBe(3)
        ->and($evaluation['statut'])->toBe(ProgressionService::INDETERMINE)
        ->and($evaluation['raisons'][0])->toContain('à recalculer')
        // Toute décision prise sur des résultats périmés est une dérogation : motif obligatoire.
        ->and(fn () => app(ProgressionService::class)->confirmer($s['etudiant'], $s['programme'], 'admis'))->toThrow(ValidationException::class, 'motif');
});

// ------------------------------------------------------------ Doublons et concurrence (verrous, index)

it('refuses repeated decisions and duplicate rows', function (): void {
    $s = controleEnExamens();
    expect(sqlState(fn () => InscriptionControle::query()->forceCreate(['session_controle_id' => $s['session']->id, 'etudiant_id' => $s['etudiant']->id, 'programme_matiere_id' => $s['C']->id, 'statut' => 'inscrite', 'eligibilite' => ['statut' => 'eligible']])))->toBe('23505');

    // Capitalisation : une seconde décision sur la même proposition est refusée.
    $nouveau = Programme::factory()->create();
    $cible = UniteEnseignement::factory()->create(['programme_id' => $nouveau->id, 'code' => 'UE1', 'semestre' => 1]);
    $s['etudiant']->update(['classe_id' => Classe::factory()->create(['programme_id' => $nouveau->id])->id]);
    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    $cap = app(CapitalisationService::class)->proposer($s['etudiant']->fresh(), ResultatAcademique::query()->where('periode', 'S1')->sole(), $s['UE1']->id, $cible, 'Décision de jury');
    $this->actingAs(User::factory()->admin()->create());
    app(CapitalisationService::class)->decider($cap, true);
    expect(fn () => app(CapitalisationService::class)->decider($cap->fresh(), false, 'Encore'))->toThrow(ValidationException::class, 'en attente')
        ->and(UeCapitalisee::query()->sole()->statut)->toBe(StatutCapitalisation::Approuvee)
        ->and(sqlState(fn () => DB::table('ue_capitalisees')->insert([...collect($cap->fresh()->getAttributes())->except('id')->all(), 'statut' => 'proposee'])))->toBe('23505');

    // Une seule décision de progression active par étudiant et programme.
    expect(sqlState(fn () => DB::table('decisions_progression')->insert([
        ['etudiant_id' => $s['etudiant']->id, 'programme_id' => $nouveau->id, 'statut_evalue' => 'indetermine', 'decision' => 'admis', 'actif' => true, 'evaluation' => '{}', 'created_at' => now(), 'updated_at' => now()],
        ['etudiant_id' => $s['etudiant']->id, 'programme_id' => $nouveau->id, 'statut_evalue' => 'indetermine', 'decision' => 'admis', 'actif' => true, 'evaluation' => '{}', 'created_at' => now(), 'updated_at' => now()],
    ])))->toBe('23505');
});

// ------------------------------------------------------------ IDOR : identifiants d'un autre programme ou d'un autre étudiant

it('rejects identifiers from another programme or another student in every Livewire action', function (): void {
    $s = controleEnExamens();
    $autre = controleEnExamens();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    // Annuler, depuis la page du programme A, une inscription d'une session du programme B.
    Livewire::test('pages::programmes.controle', ['programme' => $s['programme']])
        ->call('ouvrirAnnulation', $autre['inscription']->id)->set('motif', 'x')->call('confirmer')->assertNotFound();
    // Inscrire depuis la page A un étudiant du programme B.
    Livewire::test('pages::programmes.controle', ['programme' => $s['programme']])
        ->call('ouvrirInscription', $autre['etudiant']->id, $s['C']->id)->set('motif', 'x')->call('confirmer')->assertNotFound();
    expect($autre['inscription']->fresh()->statut)->toBe(InscriptionControle::INSCRITE);

    // Progression : ouvrir un étudiant d'un autre programme ne montre rien et ne permet aucune confirmation.
    Livewire::test('pages::programmes.progression', ['programme' => $s['programme']])
        ->call('ouvrir', $autre['etudiant']->id)->assertSet('etudiantId', null)
        ->set('decision', 'admis')->set('motif', 'x')->call('confirmer')->assertNotFound();

    // Options : valider depuis la page A un choix d'un groupe du programme B.
    $o = UniteEnseignement::factory()->create(['programme_id' => $autre['programme']->id, 'semestre' => 2, 'optionnelle' => true]);
    $groupe = app(OptionService::class)->creerGroupe($autre['programme'], 2, 'Options', 1, [$o->id]);
    app(OptionService::class)->changerStatut($groupe, 'ouvert');
    $choix = app(OptionService::class)->choisir($groupe->fresh(), $autre['etudiant'], $o);
    Livewire::test('pages::programmes.options', ['programme' => $s['programme']])->call('valider', $choix->id)->assertNotFound();

    // Étudiant : agir sur la session, le groupe ou le choix d'un autre programme / d'un autre étudiant.
    $compte = User::factory()->avecRoles(Role::Etudiant)->create();
    $s['etudiant']->forceFill(['user_id' => $compte->id])->save();
    $this->actingAs($compte);
    Livewire::test('pages::mon-parcours')->call('inscrire', $autre['session']->id, $autre['C']->id)->assertForbidden();
    Livewire::test('pages::mon-parcours')->call('annulerInscription', $autre['inscription']->id)->assertForbidden();
    Livewire::test('pages::mon-parcours')->call('choisir', $groupe->id, $o->id)->assertForbidden();
    Livewire::test('pages::mon-parcours')->call('retirer', $choix->id)->assertForbidden();
    expect($choix->fresh()->statut->value)->toBe('soumis');
});

it('denies every new workflow operation to super_admin, teachers and students at the policy boundary', function (): void {
    $s = controleEnExamens();
    $cap = new UeCapitalisee;
    $cap->forceFill(['statut' => StatutCapitalisation::Proposee, 'proposee_par' => null]);
    $choix = new ChoixOption;
    $choix->forceFill(['statut' => StatutChoixOption::Soumis, 'etudiant_id' => 0]);

    foreach ([Role::SuperAdmin, Role::Enseignant, Role::Etudiant, Role::Coordinateur] as $role) {
        $u = User::factory()->avecRoles($role)->create();
        expect($u->can('create', SessionControle::class))->toBeFalse()
            ->and($u->can('update', $s['session']))->toBeFalse()
            ->and($u->can('inscrireAdministrativement', $s['session']))->toBeFalse()
            ->and($u->can('decider', $cap))->toBeFalse()
            ->and($u->can('decider', $choix))->toBeFalse()
            ->and($u->can('configurer', ChoixOption::class))->toBeFalse()
            ->and($u->can('confirmer', DecisionProgression::class))->toBeFalse()
            ->and($u->can('figer', [ResultatAcademique::class, $s['programme']]))->toBeFalse();
    }
});

// ------------------------------------------------------------ Pagination, recherche, coût borné

it('paginates and filters the progression and resit pages, with a query count independent of cohort size', function (): void {
    $s = controleEnExamens();
    // Nom déterministe : l'étudiant inscrit doit être sur la première page (tri par nom), quels que soient les noms générés.
    $s['etudiant']->update(['nom' => 'Aaa-inscrit']);
    $classe = $s['etudiant']->classe_id;
    Etudiant::factory()->count(30)->create(['classe_id' => $classe]);
    Etudiant::factory()->create(['classe_id' => $classe, 'nom' => 'Zzrecherche', 'prenom' => 'Unique']);
    $this->actingAs(User::factory()->admin()->create());

    $compter = function (string $page) use ($s): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test("pages::programmes.{$page}", ['programme' => $s['programme']])->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    $progression = Livewire::test('pages::programmes.progression', ['programme' => $s['programme']]);
    expect($progression->instance()->etudiants->total())->toBe(32)->and(count($progression->instance()->evaluations))->toBe(25);
    $progression->set('recherche', 'zzrech')->assertSee('Zzrecherche')->assertDontSee($s['etudiant']->nom);
    // Le détail reste disponible pour un étudiant d'une autre page.
    $progression->set('recherche', '')->call('ouvrir', Etudiant::query()->where('nom', 'Zzrecherche')->value('id'))->assertSee('Zzrecherche Unique');

    Livewire::test('pages::programmes.controle', ['programme' => $s['programme']])
        ->set('filtre', 'eligible')->assertSee($s['etudiant']->nom)
        ->set('filtre', 'non_eligible')->assertDontSee('Zzrecherche');

    // Coût borné par la taille de page : 40 étudiants de plus n'ajoutent pas ~8 requêtes chacun (≈ 320 avant
    // pagination) ; seule la composition de la page (étudiant inscrit ou non) peut faire varier quelques requêtes.
    [$progressionAvant, $controleAvant] = [$compter('progression'), $compter('controle')];
    Etudiant::factory()->count(40)->create(['classe_id' => $classe]);
    expect($compter('progression'))->toBeLessThanOrEqual($progressionAvant + 5)->and($compter('controle'))->toBeLessThanOrEqual($controleAvant + 5);
});

it('shows resit registrations of students who left the programme so that they can be cancelled explicitly', function (): void {
    $s = controleEnExamens();
    $s['etudiant']->update(['classe_id' => Classe::factory()->create(['programme_id' => Programme::factory()->create()->id])->id]);
    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());

    Livewire::test('pages::programmes.controle', ['programme' => $s['programme']])
        ->assertSee('sortis du programme')
        ->call('ouvrirAnnulation', $s['inscription']->id)->set('motif', 'Transfert')->call('confirmer')->assertHasNoErrors()
        ->assertDontSee('sortis du programme');
    expect($s['inscription']->fresh()->statut)->toBe(InscriptionControle::ANNULEE);
});

it('marks a confirmed decision that differs from the current evaluation', function (): void {
    $s = cycleControle();
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    app(RoleService::class)->coordonner($coordinateur, $s['programme']);
    app(ProgressionService::class)->confirmer($s['etudiant'], $s['programme'], 'admis', 'Décision du jury');

    $this->actingAs($coordinateur);
    Livewire::test('pages::programmes.progression', ['programme' => $s['programme']])->assertSee('Diffère de')
        // Le coordinateur consulte sans pouvoir confirmer.
        ->call('ouvrir', $s['etudiant']->id)->set('decision', 'redoublement')->set('motif', 'x')->call('confirmer')->assertForbidden();
});

it('previews only the displayed page of results and resets the detail when the session changes', function (): void {
    $s = structureTest();
    notesCompletes($s);
    versionApprouvee($s['programme'], parametresComplets());
    Etudiant::factory()->count(30)->create(['classe_id' => $s['etudiant']->classe_id]);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::programmes.resultats', ['programme' => $s['programme']]);
    $apercu = $page->instance()->apercu;
    expect($apercu->total())->toBe(31)->and($apercu->items())->toHaveCount(25);

    $page->call('voirDetail', $apercu->items()[0]['etudiant']->id)->assertSee('Explication du calcul')
        ->set('session', 'controle')->assertSet('detailEtudiantId', null);
    // Aucun inscrit au contrôle : aperçu vide, jamais la cohorte principale.
    expect($page->instance()->apercu->total())->toBe(0);
});
