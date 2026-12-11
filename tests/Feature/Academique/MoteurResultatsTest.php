<?php

use App\Enums\Niveau;
use App\Enums\Role;
use App\Enums\StatutEvaluation;
use App\Enums\StatutRegleAcademique;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\JournalAudit;
use App\Models\Note;
use App\Models\Programme;
use App\Models\RegleAcademique;
use App\Models\ResultatAcademique;
use App\Models\SaisieNote;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\CorrectionNoteService;
use App\Services\MoteurResultatsService;
use App\Services\RegleAcademiqueService;
use App\Services\ResultatsAcademiquesService;
use App\Support\Fraction;
use App\Support\NoeudResultat;
use Illuminate\Validation\ValidationException;

// ------------------------------------------------------------ Calculs exacts

it('computes ECUE, UE and semester averages exactly, with inputs, weights and explanations', function (): void {
    $s = structureTest();
    notesCompletes($s);
    $s1 = moteur($s, 'S1', parametresTest());

    expect((string) noeud($s1, 'A')->moyenne)->toBe('109/10')
        ->and(noeud($s1, 'A')->entrees)->toHaveCount(3)
        ->and(noeud($s1, 'A')->explication[0])->toContain('moyenne de 2 note(s) = 13.000')
        // UE1 = (10,9 × 1 + 15 × 2) / 3 = 409/30 = 13,6333…
        ->and((string) noeud($s1, 'UE1')->moyenne)->toBe('409/30')
        ->and(noeud($s1, 'UE1')->publiee)->toBe('13.63')
        ->and(noeud($s1, 'B')->poids)->toBe('2.00')->and(noeud($s1, 'B')->basePoids)->toBe('coefficient')
        // S1 = (409/30 × 2 + 9,8 × 1) / 3 = 556/45 = 12,3555… ; avec un arrondi intermédiaire (13,63) on obtiendrait 12,35.
        ->and((string) $s1->moyenne)->toBe('556/45')
        ->and($s1->publiee)->toBe('12.36')
        ->and($s1->statut)->toBe(NoeudResultat::CALCULE);
});

it('weights by credits when the rules say so', function (): void {
    $s = structureTest();
    notesCompletes($s);
    // UE1 par crédits d'ECUE = (10,9 × 2 + 15 × 4) / 6 = 81,8/6 ; S1 par crédits d'UE = (81,8/6 × 6 + 9,8 × 4) / 10 = 12,1
    $s1 = moteur($s, 'S1', parametresTest(['ponderation_ue' => 'credits', 'ponderation_semestre' => 'credits']));

    expect((string) noeud($s1, 'UE1')->moyenne)->toBe('409/30')->and($s1->publiee)->toBe('12.10');
});

it('rounds only the published value, with the configured mode', function (): void {
    $s = structureTest();
    // C : DS 10,01 × 40 % + EXAMEN 10 × 60 % = 10,004 ; B : … on isole C dans UE2.
    saisiePubliee($s['C'], $s['etudiant'], 'DS', 'note', '10.01');
    saisiePubliee($s['C'], $s['etudiant'], 'EXAMEN', 'note', '10');
    $c = noeud(moteur($s, 'S1', parametresTest(['arrondi_decimales' => 3])), 'C');
    expect((string) $c->moyenne)->toBe('2501/250')->and($c->publiee)->toBe('10.004');

    expect(noeud(moteur($s, 'S1', parametresTest(['arrondi_decimales' => 2])), 'C')->publiee)->toBe('10.00')
        ->and(noeud(moteur($s, 'S1', parametresTest(['arrondi_decimales' => 0, 'arrondi_mode' => 'troncature'])), 'C')->publiee)->toBe('10');

    expect((new Fraction(20005, 2000))->arrondir(2))->toBe('10.00')       // 10,0025 → 10,00
        ->and((new Fraction(2001, 200))->arrondir(2))->toBe('10.01')       // 10,005 → 10,01 au demi supérieur
        ->and((new Fraction(2001, 200))->arrondir(2, 'troncature'))->toBe('10.00')
        ->and((new Fraction(1999, 200))->arrondir(1))->toBe('10.0');       // 9,995 → 10,0
});

it('compares thresholds on the published value', function (): void {
    $s = structureTest();
    // UE2 = C = 9,98 × 0,4 + 10 × 0,6 = 9,992 (exact, sous le seuil 10).
    saisiePubliee($s['C'], $s['etudiant'], 'DS', 'note', '9.98');
    saisiePubliee($s['C'], $s['etudiant'], 'EXAMEN', 'note', '10');
    expect((string) noeud(moteur($s, 'S1', parametresTest()), 'C')->moyenne)->toBe('1249/125');

    // Publiée à 0 décimale : 10 au demi supérieur (validée), 9 en troncature ; à 2 décimales : 9,99 (non validée).
    expect(noeud(moteur($s, 'S1', parametresTest(['arrondi_decimales' => 0])), 'UE2')->decision)->toBe(NoeudResultat::VALIDEE)
        ->and(noeud(moteur($s, 'S1', parametresTest(['arrondi_decimales' => 0, 'arrondi_mode' => 'troncature'])), 'UE2')->decision)->toBe(NoeudResultat::NON_VALIDEE)
        ->and(noeud(moteur($s, 'S1', parametresTest()), 'UE2')->decision)->toBe(NoeudResultat::NON_VALIDEE);
});

// ------------------------------------------------------------ Zéro, absent, dispensé, manquant, non évalué

it('keeps zero, absent, missing and not-yet-evaluated distinct', function (): void {
    $s = structureTest();
    $e = $s['etudiant'];
    saisiePubliee($s['B'], $e, 'EXAMEN', 'note', '0');                   // zéro : une vraie note
    saisiePubliee($s['A'], $e, 'DS', 'note', '12');
    saisiePubliee($s['A'], $e, 'EXAMEN', 'absent', null);                 // absent
    saisiePubliee($s['C'], $e, 'EXAMEN', 'note', '11');                   // CC manquant
    $s1 = moteur($s, 'S1', parametresTest());

    expect(noeud($s1, 'B')->statut)->toBe(NoeudResultat::CALCULE)->and(noeud($s1, 'B')->publiee)->toBe('0.00')
        ->and(noeud($s1, 'A')->statut)->toBe(NoeudResultat::INCOMPLET)->and(noeud($s1, 'A')->moyenne)->toBeNull()
        ->and(noeud($s1, 'A')->manquants[0])->toContain('absence')->toContain('jamais convertie en zéro')
        ->and(noeud($s1, 'C')->statut)->toBe(NoeudResultat::INCOMPLET)->and(noeud($s1, 'C')->manquants[0])->toContain('aucune note publiée')
        ->and($s1->statut)->toBe(NoeudResultat::INCOMPLET)->and($s1->moyenne)->toBeNull()->and($s1->decision)->toBe(NoeudResultat::NON_DETERMINEE)
        ->and(noeud(moteur($s, 'S2', parametresTest()), 'D')->statut)->toBe(NoeudResultat::NON_EVALUE);
});

it('treats exemption only by an explicit rule', function (): void {
    $s = structureTest();
    saisiePubliee($s['C'], $s['etudiant'], 'DS', 'dispense', null);
    saisiePubliee($s['C'], $s['etudiant'], 'EXAMEN', 'note', '12');

    expect(noeud(moteur($s, 'S1', parametresTest()), 'C')->statut)->toBe(NoeudResultat::NON_CALCULABLE)
        ->and(noeud(moteur($s, 'S1', parametresTest()), 'C')->explication[0])->toContain('D04');

    $c = noeud(moteur($s, 'S1', parametresTest(['dispense' => 'exclure_composante'])), 'C');
    expect($c->statut)->toBe(NoeudResultat::CALCULE)->and($c->publiee)->toBe('12.00')
        ->and(implode(' ', $c->explication))->toContain('renormalisés');
});

it('reads only published or locked sheets, never drafts, submitted or approved ones, nor historical grades', function (): void {
    $s = structureTest();
    foreach (['brouillon', 'soumise', 'en_revue', 'approuvee'] as $statut) {
        saisiePubliee($s['D'], $s['etudiant'], 'EXAMEN', 'note', '3', $statut);
    }
    Note::factory()->create(['etudiant_id' => $s['etudiant']->id, 'matiere_id' => $s['D']->matiere_id, 'valeur' => 2]);
    expect(noeud(moteur($s, 'S2', parametresTest()), 'D')->statut)->toBe(NoeudResultat::NON_EVALUE);

    saisiePubliee($s['D'], $s['etudiant'], 'EXAMEN', 'note', '16', 'verrouillee');
    expect(noeud(moteur($s, 'S2', parametresTest()), 'D')->publiee)->toBe('16.00');
});

// ------------------------------------------------------------ Règles non décidées

it('never guesses an undecided rule', function (): void {
    $s = structureTest();
    notesCompletes($s);

    expect(noeud(moteur($s, 'S1', parametresTest(['correspondance' => ['DS' => 'CONTROLE_CONTINU', 'TP' => null, 'EXAMEN' => 'EXAMEN_FINAL']])), 'A')->explication[0])->toContain('TP')->toContain('D02')
        ->and(noeud(moteur($s, 'S1', parametresTest(['combinaison' => null])), 'A')->statut)->toBe(NoeudResultat::NON_CALCULABLE)
        ->and(noeud(moteur($s, 'S1', parametresTest(['ponderation_ue' => null])), 'UE1')->explication[0])->toContain('ponderation_ue')
        ->and(moteur($s, 'S1', parametresTest(['ponderation_semestre' => null]))->statut)->toBe(NoeudResultat::NON_CALCULABLE);

    $sansSeuil = moteur($s, 'S1', parametresTest(['seuil_validation' => null]));
    expect($sansSeuil->statut)->toBe(NoeudResultat::CALCULE)->and($sansSeuil->decision)->toBe(NoeudResultat::NON_DETERMINEE)
        ->and(noeud($sansSeuil, 'UE1')->decision)->toBe(NoeudResultat::NON_DETERMINEE)
        ->and(moteur($s, 'S1', parametresTest(['compensation' => null]))->decision)->toBe(NoeudResultat::NON_DETERMINEE);
});

it('refuses an ECUE whose evaluation configuration is not verified, and missing coefficients', function (): void {
    $s = structureTest();
    notesCompletes($s);
    $s['A']->forceFill(['evaluation_statut' => StatutEvaluation::NonConfirme])->save();
    $s['C']->forceFill(['coefficient' => null])->save();
    $s1 = moteur($s, 'S1', parametresTest());

    expect(noeud($s1, 'A')->statut)->toBe(NoeudResultat::NON_CALCULABLE)
        ->and(noeud($s1, 'UE2')->explication[0])->toContain('coefficient')
        ->and($s1->statut)->toBe(NoeudResultat::NON_CALCULABLE);
});

it('excludes optional units from every total until D07 is decided', function (): void {
    $s = structureTest();
    notesCompletes($s);
    $s['UE2']->forceFill(['optionnelle' => true])->save();
    $s1 = moteur($s, 'S1', parametresTest());

    expect(noeud($s1, 'UE2')->statut)->toBe(NoeudResultat::NON_CALCULABLE)->and(implode(' ', noeud($s1, 'UE2')->explication))->toContain('D07')
        ->and($s1->statut)->toBe(NoeudResultat::NON_CALCULABLE);
});

// ------------------------------------------------------------ Décisions, compensation, année, mention

it('validates units and semesters by threshold, with or without compensation', function (): void {
    $s = structureTest();
    notesCompletes($s);

    $sans = moteur($s, 'S1', parametresTest());
    expect(noeud($sans, 'UE1')->decision)->toBe(NoeudResultat::VALIDEE)
        ->and(noeud($sans, 'UE2')->decision)->toBe(NoeudResultat::NON_VALIDEE)
        ->and($sans->decision)->toBe(NoeudResultat::NON_VALIDEE);

    $semestre = moteur($s, 'S1', parametresTest(['compensation' => 'semestre']));
    expect($semestre->decision)->toBe(NoeudResultat::VALIDEE_COMPENSATION)
        ->and(noeud($semestre, 'UE2')->decision)->toBe(NoeudResultat::VALIDEE_COMPENSATION)
        ->and(noeud($semestre, 'UE1')->decision)->toBe(NoeudResultat::VALIDEE);
});

it('computes the year and applies annual compensation and mentions only when configured', function (): void {
    $s = structureTest();
    notesCompletes($s);

    // Année = (556/45 + 16) / 2 = 1276/90 = 14,1777…
    $egaux = moteur($s, 'ANNEE', parametresTest(['compensation' => 'annee']));
    expect((string) $egaux->moyenne)->toBe('638/45')->and($egaux->publiee)->toBe('14.18')
        ->and($egaux->decision)->toBe(NoeudResultat::VALIDEE_COMPENSATION)
        ->and(noeud($egaux, 'UE2')->decision)->toBe(NoeudResultat::VALIDEE_COMPENSATION)
        // S1 seul : décision reportée à l'année ; l'année validée par compensation acquiert S1 par compensation.
        ->and(moteur($s, 'S1', parametresTest(['compensation' => 'annee']))->decision)->toBe(NoeudResultat::NON_DETERMINEE)
        ->and(noeud($egaux, 'S1')->decision)->toBe(NoeudResultat::VALIDEE_COMPENSATION)
        ->and($egaux->mention)->toBe('M3');

    // Par crédits des semestres : (556/45 × 10 + 16 × 5) / 15 = 13,57…
    expect(moteur($s, 'ANNEE', parametresTest(['compensation' => 'annee', 'ponderation_annee' => 'credits']))->publiee)->toBe('13.57')
        ->and(moteur($s, 'ANNEE', parametresTest())->decision)->toBe(NoeudResultat::NON_VALIDEE)
        ->and(moteur($s, 'ANNEE', parametresTest())->mention)->toBeNull()
        ->and(moteur($s, 'ANNEE', parametresTest(['compensation' => 'annee', 'mentions' => null]))->mention)->toBeNull();
});

it('keeps repeaters, transfers and partial enrolment explicit rather than guessed', function (): void {
    $s = structureTest();
    notesCompletes($s);
    // Transfert : la note publiée reste attachée au programme d'origine ; le nouveau programme ne la voit pas.
    $autre = Programme::factory()->create(['niveau' => Niveau::L1]);
    UniteEnseignement::factory()->create(['programme_id' => $autre->id, 'semestre' => 1]);
    $s['etudiant']->update(['classe_id' => Classe::factory()->create(['programme_id' => $autre->id])->id]);

    expect(moteur($s, 'S1', parametresTest())->publiee)->toBe('12.36')
        ->and(app(MoteurResultatsService::class)->calculer($s['etudiant'], $autre->fresh(), 'S1', versionTest($autre, parametresTest()))->statut)
        ->toBeIn([NoeudResultat::NON_EVALUE, NoeudResultat::NON_CALCULABLE]);
});

// ------------------------------------------------------------ Arithmétique exacte

it('does exact rational arithmetic and refuses overflow', function (): void {
    $tiers = new Fraction(1, 3);
    expect((string) $tiers->plus($tiers)->plus($tiers))->toBe('1/1')
        ->and((string) new Fraction(10, -4))->toBe('-5/2')
        ->and(Fraction::depuisDecimal('12,5')?->comparer(new Fraction(25, 2)))->toBe(0)
        ->and(Fraction::depuisDecimal('1.234'))->toBeNull()
        ->and((string) Fraction::depuisTexte('556/45'))->toBe('556/45')
        ->and(fn () => (new Fraction(PHP_INT_MAX))->plus(new Fraction(PHP_INT_MAX)))->toThrow(OverflowException::class)
        ->and(fn () => new Fraction(1, 0))->toThrow(InvalidArgumentException::class);
});

// ------------------------------------------------------------ Versions de règles (gouvernance)

it('versions rules: draft, approval by another account, immutability, one version in force', function (): void {
    $s = structureTest();
    $annee = $s['programme']->anneeUniversitaire;
    $auteur = User::factory()->avecRoles(Role::AdminAcademique)->create();
    $approbateur = User::factory()->avecRoles(Role::AdminAcademique)->create();
    $service = app(RegleAcademiqueService::class);

    $this->actingAs($auteur);
    $v1 = $service->creer($annee, 'Règles test', parametresTest(['seuil_validation' => null]));
    expect($v1->version)->toBe(1)->and($service->parametresNonDecides($v1))->toContain('Seuil de validation (D04)')
        // Une version incomplète n'est ni soumise ni activée.
        ->and(fn () => $service->soumettre($v1))->toThrow(ValidationException::class, 'Version incomplète')
        ->and(fn () => $service->approuver($v1))->toThrow(ValidationException::class, 'Seule une version soumise');
    $service->modifier($v1, 'Règles test', parametresComplets());
    $service->soumettre($v1);
    expect($auteur->can('approuver', $v1->fresh()))->toBeFalse()
        ->and(fn () => $service->approuver($v1))->toThrow(ValidationException::class, 'ne peut pas l\'approuver lui-même')
        ->and(fn () => $service->modifier($v1->fresh(), 'Y', parametresComplets()))->toThrow(ValidationException::class, 'Seul un brouillon')
        ->and(fn () => $service->creer($annee, 'X', parametresTest(['seuil_validation' => '25'])))->toThrow(ValidationException::class)
        ->and(fn () => $service->creer($annee, 'X', parametresTest(['correspondance' => ['DS' => 'INCONNUE']])))->toThrow(ValidationException::class)
        ->and($service->enVigueur($s['programme']))->toBeNull();

    $this->actingAs($approbateur);
    expect($approbateur->can('approuver', $v1->fresh()))->toBeTrue();
    $service->approuver($v1);
    expect($service->enVigueur($s['programme'])?->id)->toBe($v1->id)
        ->and(fn () => $service->modifier($v1->fresh(), 'Y', parametresComplets()))->toThrow(ValidationException::class, 'Seul un brouillon');

    $v2 = $service->soumettre($service->creer($annee, 'Règles test 2', parametresComplets()));
    $this->actingAs($auteur);
    $service->approuver($v2);

    expect($v1->fresh()->statut)->toBe(StatutRegleAcademique::Retiree)
        ->and($service->enVigueur($s['programme'])?->id)->toBe($v2->id)
        ->and(JournalAudit::query()->where('action', 'like', 'regles_academiques.%')->orderBy('id')->pluck('action')->all())
        ->toBe(['regles_academiques.creee', 'regles_academiques.modifiee', 'regles_academiques.soumise', 'regles_academiques.approuvee', 'regles_academiques.creee', 'regles_academiques.soumise', 'regles_academiques.retiree', 'regles_academiques.approuvee'])
        ->and(sqlState(fn () => RegleAcademique::query()->whereKey($v1->id)->update(['statut' => 'approuvee'])))->toBe('23505');
});

it('reserves rules and results to academic administration', function (): void {
    $s = structureTest();
    $version = versionTest($s['programme'], parametresTest());
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    $s['programme']->coordinateurs()->attach($coordinateur->id);

    foreach ([Role::Scolarite, Role::Enseignant, Role::Etudiant, Role::SuperAdmin] as $role) {
        $user = User::factory()->avecRoles($role)->create();
        expect($user->can('viewAny', RegleAcademique::class))->toBeFalse()
            ->and($user->can('update', $version))->toBeFalse()
            ->and($user->can('voirProgramme', [ResultatAcademique::class, $s['programme']]))->toBeFalse()
            ->and($user->can('figer', [ResultatAcademique::class, $s['programme']]))->toBeFalse();
    }

    expect($coordinateur->can('voirProgramme', [ResultatAcademique::class, $s['programme']]))->toBeTrue()
        ->and($coordinateur->can('figer', [ResultatAcademique::class, $s['programme']]))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('figer', [ResultatAcademique::class, $s['programme']]))->toBeTrue();
});

// ------------------------------------------------------------ Figeage, correction, recalcul

it('freezes only with approved rules, idempotently, with a reproducible detail', function (): void {
    $s = structureTest();
    notesCompletes($s);
    $this->actingAs(User::factory()->admin()->create());
    $resultats = app(ResultatsAcademiquesService::class);

    expect(fn () => $resultats->figer($s['programme'], 'S1'))->toThrow(ValidationException::class, 'Aucune version de règles approuvée');
    versionTest($s['programme'], parametresTest()); // un brouillon ne suffit pas
    expect(fn () => $resultats->figer($s['programme'], 'S1'))->toThrow(ValidationException::class);

    $version = versionApprouvee($s['programme'], parametresTest());
    expect(fn () => $resultats->figer($s['programme'], 'S5'))->toThrow(ValidationException::class, 'Période invalide')
        ->and($resultats->figer($s['programme'], 'S1'))->toBe(1)
        ->and($resultats->figer($s['programme'], 'S1'))->toBe(0);

    $resultat = ResultatAcademique::query()->sole();
    expect($resultat->moyenne)->toBe('12.360')->and($resultat->moyenne_exacte)->toBe('556/45')
        ->and($resultat->decision)->toBe('non_validee')->and($resultat->regle_academique_id)->toBe($version->id)
        ->and($resultat->detail['regles']['version'])->toBe($version->version)
        ->and($resultat->detail['arbre']['enfants'][0]['code'])->toBe('UE1')
        ->and($resultats->officielsPour($s['etudiant']))->toHaveCount(1)
        // Un seul résultat actif par étudiant, programme et période, garanti par la base.
        ->and(sqlState(fn () => ResultatAcademique::query()->forceCreate(collect($resultat->getAttributes())->except(['id'])->all())))->toBe('23505');
});

it('flags frozen results after an approved correction and replaces them only by an explicit, journaled recalculation', function (): void {
    $s = structureTest();
    notesCompletes($s);
    $demandeur = User::factory()->admin()->create();
    $decideur = User::factory()->admin()->create();
    versionApprouvee($s['programme'], parametresTest());
    $this->actingAs($demandeur);
    $resultats = app(ResultatsAcademiquesService::class);
    $resultats->figer($s['programme'], 'S1');
    $avant = ResultatAcademique::query()->sole();

    // C : DS 8 → 13 ; C = 13 × 0,4 + 11 × 0,6 = 11,8 ; S1 = (409/30 × 2 + 11,8) / 3 = 13,02
    $saisie = SaisieNote::query()->where('etudiant_id', $s['etudiant']->id)->where('valeur', '8.00')->sole();
    $correction = app(CorrectionNoteService::class)->demander($saisie, 'note', '13', 'Erreur de report');
    $this->actingAs($decideur);
    app(CorrectionNoteService::class)->decider($correction, true);

    $signale = $avant->fresh();
    expect($signale->a_recalculer)->toBeTrue()->and($signale->moyenne)->toBe('12.360')->and($signale->actif)->toBeTrue()
        ->and($signale->motif_recalcul)->toContain("n° {$correction->id}")
        ->and(fn () => $resultats->recalculer($signale, ' '))->toThrow(ValidationException::class);

    $nouveau = $resultats->recalculer($signale, 'Correction approuvée');
    expect($nouveau->fresh()->moyenne)->toBe('13.020')->and($nouveau->remplace_id)->toBe($avant->id)->and($nouveau->a_recalculer)->toBeFalse()
        ->and($avant->fresh()->actif)->toBeFalse()->and($avant->fresh()->moyenne)->toBe('12.360')
        ->and(fn () => $resultats->recalculer($avant->fresh(), 'Encore'))->toThrow(ValidationException::class, 'déjà été remplacé')
        ->and(JournalAudit::query()->where('action', 'resultat.recalcule')->sole()->details)->toMatchArray([
            'remplace' => $avant->id, 'avant' => ['moyenne' => '12.360', 'statut' => 'calcule', 'decision' => 'non_validee'],
            'apres' => ['moyenne' => '13.02', 'statut' => 'calcule', 'decision' => 'validee'],
        ]);
});

// ------------------------------------------------------------ Pages

it('lets academic admins draft rules with undecided parameters, submit only complete versions, and another admin approve them', function (): void {
    $s = structureTest();
    $auteur = User::factory()->avecRoles(Role::AdminAcademique)->create();
    $this->actingAs($auteur)->get(route('regles-academiques.index'))->assertOk()->assertSee('Aucune version de règles');

    Livewire::test('pages::regles-academiques')
        ->call('nouvelle')
        ->set('annee_id', (string) $s['programme']->annee_universitaire_id)
        ->set('libelle', 'Projet de règlement')
        ->set('p.ponderation_ue', 'coefficient')
        ->set('mentions', "12 = Assez bien\n10 = Passable")
        ->call('enregistrer')->assertHasNoErrors()
        ->assertSee('Projet de règlement')->assertSee('en attente')
        ->assertDontSee('wire:click="approuver(', false);

    $version = RegleAcademique::query()->sole();
    expect($version->parametres['seuil_validation'])->toBeNull()
        ->and($version->parametres['ponderation_ue'])->toBe('coefficient')
        ->and($version->parametres['mentions'][0])->toBe(['seuil' => '12', 'libelle' => 'Assez bien']);

    Livewire::test('pages::regles-academiques')->call('soumettre', $version->id)->assertHasErrors('parametres');
    app(RegleAcademiqueService::class)->modifier($version, 'Projet de règlement', parametresComplets());
    Livewire::test('pages::regles-academiques')->call('soumettre', $version->id)->assertHasNoErrors();
    Livewire::test('pages::regles-academiques')->call('approuver', $version->id)->assertForbidden();

    $this->actingAs(User::factory()->avecRoles(Role::AdminAcademique)->create());
    Livewire::test('pages::regles-academiques')->call('approuver', $version->id)->assertHasNoErrors();
    expect($version->fresh()->statut)->toBe(StatutRegleAcademique::Approuvee);
    Livewire::test('pages::regles-academiques')->call('ouvrir', $version->id)->assertForbidden();

    foreach ([Role::Scolarite, Role::Coordinateur, Role::Enseignant, Role::SuperAdmin] as $role) {
        $this->actingAs(User::factory()->avecRoles($role)->create())->get(route('regles-academiques.index'))->assertForbidden();
    }
});

it('previews, explains and freezes programme results; coordinators only read; others are refused', function (): void {
    $s = structureTest();
    notesCompletes($s);
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('programmes.resultats', $s['programme']))->assertOk()->assertSee('Aucune version de règles applicable');
    $brouillon = versionTest($s['programme'], parametresTest());
    Livewire::test('pages::programmes.resultats', ['programme' => $s['programme']])
        ->set('version_id', (string) $brouillon->id)
        ->assertSee('Simulation')->assertSee('12,36')->assertDontSee('Figer S1')
        ->call('figer')->assertHasErrors('periode');
    expect(ResultatAcademique::query()->count())->toBe(0);

    versionApprouvee($s['programme'], parametresTest());
    Livewire::test('pages::programmes.resultats', ['programme' => $s['programme']])
        ->assertSee('Figer S1')->assertSee('Non figé')
        ->call('voirDetail', $s['etudiant']->id)->assertSee('Explication du calcul (aperçu)')->assertSee('556/45')->assertSee('Moyenne pondérée par coefficient')
        ->call('figer')->assertSee('v'.RegleAcademique::query()->where('statut', 'approuvee')->value('version'));
    expect(ResultatAcademique::query()->where('actif', true)->count())->toBe(1);

    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    $s['programme']->coordinateurs()->attach($coordinateur->id);
    $this->actingAs($coordinateur);
    Livewire::test('pages::programmes.resultats', ['programme' => $s['programme']])
        ->assertSee('12,36')->assertDontSee('Figer S1')
        ->call('figer')->assertForbidden();
    Livewire::test('pages::programmes.resultats', ['programme' => $s['programme']])
        ->call('ouvrirRecalcul', ResultatAcademique::query()->value('id'))->assertForbidden();

    foreach ([Role::Scolarite, Role::Enseignant, Role::Etudiant] as $role) {
        $this->actingAs(User::factory()->avecRoles($role)->create())->get(route('programmes.resultats', $s['programme']))->assertForbidden();
    }
});

it('shows students only their frozen official results, never a preview', function (): void {
    $s = structureTest();
    notesCompletes($s);
    $compte = User::factory()->avecRoles(Role::Etudiant)->create();
    $s['etudiant']->forceFill(['user_id' => $compte->id])->save();
    versionApprouvee($s['programme'], parametresTest(['mentions' => [['seuil' => '12', 'libelle' => 'Mention test']]]));

    $this->actingAs($compte);
    Livewire::test('pages::mes-notes')->assertDontSee('Résultats officiels')->assertDontSee('12,36');

    $this->actingAs(User::factory()->admin()->create());
    app(ResultatsAcademiquesService::class)->figer($s['programme'], 'S1');
    $autre = Etudiant::factory()->create(['classe_id' => $s['etudiant']->classe_id]);
    saisiePubliee($s['D'], $autre, 'EXAMEN', 'note', '19.75');

    $this->actingAs($compte);
    Livewire::test('pages::mes-notes')->assertSee('Résultats officiels')->assertSee('12,36')->assertSee('Non validé')->assertDontSee('19,75');
});
