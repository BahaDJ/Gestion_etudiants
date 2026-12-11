<?php

use App\Enums\Niveau;
use App\Enums\Role;
use App\Enums\StatutCapitalisation;
use App\Enums\StatutChoixOption;
use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\DecisionProgression;
use App\Models\Etudiant;
use App\Models\InscriptionControle;
use App\Models\JournalAudit;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\ResultatAcademique;
use App\Models\UeCapitalisee;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\CapitalisationService;
use App\Services\EligibiliteControleService;
use App\Services\FeuilleNotesService;
use App\Services\MoteurResultatsService;
use App\Services\OptionService;
use App\Services\ProgressionService;
use App\Services\RegleEvaluationService;
use App\Services\ResultatsAcademiquesService;
use App\Services\SessionControleService;
use App\Support\NoeudResultat;
use Illuminate\Validation\ValidationException;

// ------------------------------------------------------------ Session de contrôle

it('runs a resit session: eligibility from frozen results, registration, dedicated sheet, separate frozen resit result', function (): void {
    $s = cycleControle();
    $controle = app(SessionControleService::class);
    $eligibilite = app(EligibiliteControleService::class);

    $avant = $eligibilite->evaluer($s['session'], $s['etudiant']);
    expect($avant['statut'])->toBe(EligibiliteControleService::ELIGIBLE)
        // Seuls les éléments de l'UE non validée (UE2 → C) ; jamais ceux de l'UE validée.
        ->and(array_column($avant['matieres'], 'code'))->toBe(['C'])
        ->and(fn () => $controle->inscrire($s['session'], $s['etudiant'], $s['C'], false))->toThrow(ValidationException::class, 'pas ouvertes');

    $controle->avancer($s['session']);
    $compte = User::factory()->avecRoles(Role::Etudiant)->create();
    $s['etudiant']->forceFill(['user_id' => $compte->id])->save();
    $this->actingAs($compte);
    expect($compte->can('sInscrire', $s['session']->fresh()))->toBeTrue();
    $inscription = $controle->inscrire($s['session']->fresh(), $s['etudiant'], $s['C'], false);

    expect($inscription->eligibilite['statut'])->toBe('eligible')
        ->and(fn () => $controle->inscrire($s['session']->fresh(), $s['etudiant'], $s['C'], false))->toThrow(ValidationException::class, 'Déjà inscrit')
        ->and(fn () => $controle->inscrire($s['session']->fresh(), $s['etudiant'], $s['A'], false))->toThrow(ValidationException::class, 'Inscription refusée')
        ->and(fn () => $controle->inscrire($s['session']->fresh(), $s['etudiant'], $s['A'], true, 'Dérogation'))->toThrow(ValidationException::class, 'Inscription refusée');

    $this->actingAs($s['admin']);
    $controle->avancer($s['session']->fresh());
    $autre = Etudiant::factory()->create(['classe_id' => $s['etudiant']->classe_id]);

    // La feuille de contrôle n'accepte que les inscrits.
    $feuille = app(FeuilleNotesService::class)->creer($s['C']->fresh(), TypeNote::EXAMEN, 'Contrôle C', $s['session']->fresh());
    expect(app(FeuilleNotesService::class)->etudiants($feuille)->pluck('id')->all())->toBe([$s['etudiant']->id])
        ->and(fn () => app(FeuilleNotesService::class)->creer($s['C']->fresh(), TypeNote::DS, 'Contrôle DS', $s['session']->fresh()))->toThrow(ValidationException::class, 'Feuille de contrôle impossible')
        ->and(fn () => app(FeuilleNotesService::class)->enregistrerSaisies($feuille, [$autre->id => ['statut' => 'note', 'valeur' => '15']]))->toThrow(ValidationException::class);
    app(FeuilleNotesService::class)->supprimer($feuille);

    expect(fn () => app(ResultatsAcademiquesService::class)->figer($s['programme'], 'S1', 'controle'))->toThrow(ValidationException::class, 'clôture');
    publierControle($s['session'], $s['C'], [$s['etudiant']->id => ['statut' => 'note', 'valeur' => '13']]);
    $this->actingAs($s['admin']);
    $controle->avancer($s['session']->fresh());
    expect(app(ResultatsAcademiquesService::class)->figer($s['programme'], 'S1', 'controle'))->toBe(1);

    // C = 8 × 0,4 + 13 × 0,6 = 11 → UE2 validée ; S1 = (409/30 × 2 + 11) / 3 = 574/45 ; la session principale est conservée.
    $principal = ResultatAcademique::query()->where('session', 'principale')->where('periode', 'S1')->sole();
    $rattrapage = ResultatAcademique::query()->where('session', 'controle')->sole();
    expect($principal->actif)->toBeTrue()->and($principal->moyenne)->toBe('12.360')
        ->and($rattrapage->moyenne_exacte)->toBe('574/45')->and($rattrapage->decision)->toBe(NoeudResultat::VALIDEE)
        ->and(app(ResultatsAcademiquesService::class)->officiel($s['etudiant'], $s['programme'], 'S1')?->id)->toBe($rattrapage->id)
        ->and(JournalAudit::query()->whereIn('action', ['controle.session_creee', 'controle.inscription', 'controle.session_statut'])->count())->toBe(5);
});

it('applies the configured resit effect and absence rule, never guessing', function (): void {
    foreach ([
        [['controle_effet' => 'meilleure_note'], ['statut' => 'note', 'valeur' => '9'], '49/5'],            // max(11 ; 9) = 11 → C = 9,8
        [['controle_effet' => 'remplace'], ['statut' => 'note', 'valeur' => '9'], '43/5'],                  // 8 × 0,4 + 9 × 0,6 = 8,6
        [['controle_absence' => 'note_principale_conservee'], ['statut' => 'absent'], '49/5'],
        [['controle_absence' => 'incomplet'], ['statut' => 'absent'], null],
    ] as [$parametres, $saisie, $attendu]) {
        $s = cycleControle($parametres);
        app(SessionControleService::class)->avancer($s['session']);
        app(SessionControleService::class)->inscrire($s['session']->fresh(), $s['etudiant'], $s['C'], true, 'Inscription par la scolarité');
        app(SessionControleService::class)->avancer($s['session']->fresh());
        publierControle($s['session'], $s['C'], [$s['etudiant']->id => $saisie]);
        $c = noeud(app(MoteurResultatsService::class)->calculer($s['etudiant'], $s['programme'], 'S1', $s['session']->regleAcademique, 'controle'), 'C');

        expect($c->moyenne === null ? null : (string) $c->moyenne)->toBe($attendu);
    }

    // Effet non décidé : la note de contrôle n'est jamais appliquée par défaut.
    $s = cycleControle();
    expect(noeud(app(MoteurResultatsService::class)->calculer($s['etudiant'], $s['programme'], 'S1', versionTest($s['programme'], parametresComplets(['controle_effet' => null])), 'controle'), 'C')->moyenne)->not->toBeNull();
});

it('reports undetermined eligibility when rules or official results are missing', function (): void {
    $s = cycleControle(['controle_eligibilite' => null]);
    expect(app(EligibiliteControleService::class)->evaluer($s['session'], $s['etudiant'])['statut'])->toBe(EligibiliteControleService::INDETERMINE);

    $s = cycleControle();
    ResultatAcademique::query()->update(['actif' => false]);
    expect(app(EligibiliteControleService::class)->evaluer($s['session'], $s['etudiant'])['raison'])->toContain('non figé')
        ->and(fn () => app(SessionControleService::class)->avancer($s['session']))->toThrow(ValidationException::class, 'Aucun résultat');

    // Seuil de l'élément : « sous le seuil » exclut un ECUE au-dessus du seuil.
    $s = cycleControle(['controle_eligibilite' => 'ecue_sous_seuil_des_ue_non_validees']);
    expect(app(EligibiliteControleService::class)->evaluer($s['session'], $s['etudiant'])['matieres'][0]['statut'])->toBe(EligibiliteControleService::ELIGIBLE)
        ->and(fn () => app(SessionControleService::class)->creer($s['programme'], 1, 'Doublon', today()->toDateString(), today()->toDateString()))->toThrow(ValidationException::class, 'existe déjà')
        ->and(fn () => app(SessionControleService::class)->creer($s['programme'], 5, 'Hors niveau', today()->toDateString(), today()->toDateString()))->toThrow(ValidationException::class, 'Semestre hors');
});

// ------------------------------------------------------------ Capitalisation

it('capitalises an acquired UE only by an explicit, approved recognition, and applies it in the new programme', function (): void {
    $s = structureTest();
    notesCompletes($s);
    versionApprouvee($s['programme'], parametresComplets());
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    app(ResultatsAcademiquesService::class)->figer($s['programme'], 'S1');
    $source = ResultatAcademique::query()->sole();

    // Redoublement dans le programme de l'année suivante (nouvelle structure : crédits de l'UE modifiés).
    $nouveau = Programme::factory()->create(['niveau' => Niveau::L1]);
    $ue1 = UniteEnseignement::factory()->create(['programme_id' => $nouveau->id, 'code' => 'UE1', 'semestre' => 1, 'coefficient' => '2', 'credits' => 5]);
    $pm = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $ue1->id, 'code_ecue' => 'A2']);
    app(RegleEvaluationService::class)->definir($pm, ['EXAMEN_FINAL' => 100]);
    $s['etudiant']->update(['classe_id' => Classe::factory()->create(['programme_id' => $nouveau->id])->id]);
    $service = app(CapitalisationService::class);

    $candidates = collect($service->candidates($s['etudiant']->fresh()));
    expect($candidates->pluck('ue.code')->all())->toBe(['UE1'])->and($candidates->first()['eligible'])->toBeTrue()
        ->and(fn () => $service->proposer($s['etudiant']->fresh(), $source, $s['UE2']->id, $ue1, 'x'))->toThrow(ValidationException::class, 'non capitalisable')
        ->and(fn () => $service->proposer($s['etudiant']->fresh(), $source, $s['UE1']->id, $s['UE2'], 'x'))->toThrow(ValidationException::class, 'programme actuellement suivi')
        ->and(fn () => $service->proposer($s['etudiant']->fresh(), $source, $s['UE1']->id, $ue1, ' '))->toThrow(ValidationException::class, 'justification');

    $scolarite = User::factory()->avecRoles(Role::Scolarite)->create();
    $this->actingAs($scolarite);
    $cap = $service->proposer($s['etudiant']->fresh(), $source, $s['UE1']->id, $ue1, 'UE identique, décision de jury');
    expect($cap->moyenne_exacte)->toBe('409/30')->and($cap->credits)->toBe(6)
        ->and(JournalAudit::query()->where('action', 'capitalisation.proposee')->sole()->details['differences'])->toBe(['crédits 6 → 5'])
        ->and(fn () => $service->proposer($s['etudiant']->fresh(), $source, $s['UE1']->id, $ue1, 'Encore'))->toThrow(ValidationException::class, 'déjà')
        ->and($scolarite->can('decider', $cap))->toBeFalse()
        ->and(fn () => $service->decider($cap, true))->toThrow(ValidationException::class, 'autre compte');

    $this->actingAs($admin);
    $service->decider($cap, true);
    $version = versionApprouvee($nouveau, parametresComplets());
    $s1 = app(MoteurResultatsService::class)->calculer($s['etudiant'], $nouveau->fresh(), 'S1', $version);
    expect(noeud($s1, 'UE1')->decision)->toBe(NoeudResultat::VALIDEE)->and((string) noeud($s1, 'UE1')->moyenne)->toBe('409/30')
        ->and(implode(' ', noeud($s1, 'UE1')->explication))->toContain('UE capitalisée');

    expect(fn () => $service->revoquer($cap->fresh(), ''))->toThrow(ValidationException::class);
    $service->revoquer($cap->fresh(), 'Erreur de reconnaissance');
    expect($cap->fresh()->statut)->toBe(StatutCapitalisation::Revoquee)
        ->and(noeud(app(MoteurResultatsService::class)->calculer($s['etudiant'], $nouveau->fresh(), 'S1', $version), 'UE1')->statut)->toBe(NoeudResultat::NON_EVALUE);

    foreach ([Role::Enseignant, Role::Etudiant, Role::Coordinateur, Role::SuperAdmin] as $role) {
        expect(User::factory()->avecRoles($role)->create()->can('create', UeCapitalisee::class))->toBeFalse();
    }
});

it('follows the capitalisation rule of the year of acquisition', function (): void {
    $s = structureTest();
    notesCompletes($s);
    versionApprouvee($s['programme'], parametresComplets(['capitalisation' => 'aucune']));
    $this->actingAs(User::factory()->admin()->create());
    app(ResultatsAcademiquesService::class)->figer($s['programme'], 'S1');
    $s['etudiant']->update(['classe_id' => Classe::factory()->create(['programme_id' => Programme::factory()->create()->id])->id]);

    expect(collect(app(CapitalisationService::class)->candidates($s['etudiant']->fresh()))->pluck('eligible')->all())->toBe([false]);
});

// ------------------------------------------------------------ Options

it('lets students choose optional UEs within the configured group, period and limit, with administrative validation', function (): void {
    $s = structureTest();
    $o1 = UniteEnseignement::factory()->create(['programme_id' => $s['programme']->id, 'code' => 'UEO1', 'semestre' => 1, 'optionnelle' => true]);
    $o2 = UniteEnseignement::factory()->create(['programme_id' => $s['programme']->id, 'code' => 'UEO2', 'semestre' => 1, 'optionnelle' => true]);
    $options = app(OptionService::class);
    $this->actingAs(User::factory()->admin()->create());

    expect(fn () => $options->creerGroupe($s['programme'], 1, 'Options', 1, [$o1->id, $s['UE1']->id]))->toThrow(ValidationException::class, 'optionnelles')
        ->and(fn () => $options->creerGroupe($s['programme'], 1, 'Options', 3, [$o1->id, $o2->id]))->toThrow(ValidationException::class, 'nombre de choix');
    $groupe = $options->creerGroupe($s['programme'], 1, 'Options S1', 1, [$o1->id, $o2->id]);
    expect(fn () => $options->creerGroupe($s['programme'], 1, 'Autre', 1, [$o1->id]))->toThrow(ValidationException::class, 'autre groupe')
        ->and(fn () => $options->choisir($groupe, $s['etudiant'], $o1))->toThrow(ValidationException::class, 'pas ouverte');

    $options->changerStatut($groupe, 'ouvert');
    $choix = $options->choisir($groupe->fresh(), $s['etudiant'], $o1);
    expect(fn () => $options->choisir($groupe->fresh(), $s['etudiant'], $o1))->toThrow(ValidationException::class, 'déjà choisie')
        ->and(fn () => $options->choisir($groupe->fresh(), $s['etudiant'], $o2))->toThrow(ValidationException::class, 'maximal')
        ->and(fn () => $options->choisir($groupe->fresh(), $s['etudiant'], $s['UE1']))->toThrow(ValidationException::class, 'ne fait pas partie')
        ->and(fn () => $options->choisir($groupe->fresh(), Etudiant::factory()->create(), $o1))->toThrow(ValidationException::class, 'votre programme');

    $options->retirer($choix);
    $choix = $options->choisir($groupe->fresh(), $s['etudiant'], $o2);
    expect(fn () => $options->decider($choix, false))->toThrow(ValidationException::class, 'motif');
    $options->decider($choix, true);
    expect(fn () => $options->retirer($choix->fresh()))->toThrow(ValidationException::class, 'décision administrative')
        ->and($options->incomplets($groupe->fresh()))->toHaveCount(0);

    // Hors période : plus aucun choix.
    $options->changerStatut($groupe->fresh(), 'ferme');
    $autre = Etudiant::factory()->create(['classe_id' => $s['etudiant']->classe_id]);
    expect(fn () => $options->choisir($groupe->fresh(), $autre, $o1))->toThrow(ValidationException::class, 'pas ouverte')
        ->and($options->incomplets($groupe->fresh())->pluck('etudiant.id')->all())->toBe([$autre->id]);

    // Moteur : seule l'UE choisie est retenue ; sans choix, le semestre est non calculable (jamais de choix automatique).
    notesCompletes($s);
    $version = versionTest($s['programme'], parametresComplets());
    $s1 = app(MoteurResultatsService::class)->calculer($s['etudiant'], $s['programme']->fresh(), 'S1', $version);
    expect(collect($s1->enfants)->pluck('code')->all())->toBe(['UE1', 'UE2', 'UEO2'])
        ->and(app(MoteurResultatsService::class)->calculer($autre, $s['programme']->fresh(), 'S1', $version)->explication)->toContain('Choix d\'UE optionnelles incomplet (D-OPT-01) : « Options S1 » : 0 choix validé(s) sur 1.');

    $options->annuler($choix->fresh(), 'Changement accordé par le jury');
    expect($choix->fresh()->statut)->toBe(StatutChoixOption::Annule)
        ->and(JournalAudit::query()->where('action', 'like', 'options.%')->count())->toBe(8);
});

// ------------------------------------------------------------ Crédits et progression

it('counts credits from official results and evaluates progression only from approved rules', function (): void {
    $s = structureTest();
    notesCompletes($s);
    $version = versionApprouvee($s['programme'], parametresComplets(['compensation' => 'semestre', 'progression' => 'credits_minimum', 'progression_credits_min' => 12, 'credits_compensation' => 'acquis']));
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    foreach (['S1', 'S2', 'ANNEE'] as $periode) {
        app(ResultatsAcademiquesService::class)->figer($s['programme'], $periode);
    }
    $progression = app(ProgressionService::class);

    // S1 validé par compensation : UE2 compensée, crédits acquis selon les règles.
    $credits = $progression->credits($s['etudiant'], $s['programme']);
    expect($credits['totaux'])->toBe(['tentes' => 15, 'acquis' => 15, 'capitalises' => 0, 'non_acquis' => 0, 'indetermines' => 0, 'optionnels' => 0])
        ->and(collect($credits['lignes'])->firstWhere('code', 'UE2')['statut'])->toBe('acquis_par_compensation')
        ->and($progression->evaluer($s['etudiant'], $s['programme'])['statut'])->toBe(ProgressionService::ADMIS);

    expect(fn () => $progression->confirmer($s['etudiant'], $s['programme'], 'redoublement'))->toThrow(ValidationException::class, 'dérogation');
    $progression->confirmer($s['etudiant'], $s['programme'], 'admis');
    $progression->confirmer($s['etudiant'], $s['programme'], 'redoublement', 'Décision du jury');
    expect(DecisionProgression::query()->where('actif', true)->sole()->decision)->toBe('redoublement')
        ->and(DecisionProgression::query()->count())->toBe(2)
        ->and(JournalAudit::query()->where('action', 'progression.confirmee')->latest('id')->first()?->details['derogation'])->toBeTrue();

    // Règle « crédits minimum » et UE compensée non créditée : 11 < 12 → redoublement, UE2 restante.
    $version->forceFill(['parametres' => parametresComplets(['compensation' => 'semestre', 'progression' => 'credits_minimum', 'progression_credits_min' => 12, 'credits_compensation' => 'non_acquis'])])->save();
    $evaluation = $progression->evaluer($s['etudiant'], $s['programme']);
    expect($evaluation['statut'])->toBe(ProgressionService::REDOUBLEMENT)->and($evaluation['restantes'])->toBe(['UE2'])
        ->and($evaluation['credits']['totaux']['acquis'])->toBe(11);

    $version->forceFill(['parametres' => parametresComplets(['progression' => null])])->save();
    expect($progression->evaluer($s['etudiant'], $s['programme'])['statut'])->toBe(ProgressionService::INDETERMINE);
});

it('holds progression while a resit or an option choice is pending', function (): void {
    $s = cycleControle();
    app(SessionControleService::class)->avancer($s['session']);
    app(SessionControleService::class)->inscrire($s['session']->fresh(), $s['etudiant'], $s['C'], true, 'Inscription par la scolarité');
    expect(app(ProgressionService::class)->evaluer($s['etudiant'], $s['programme'])['statut'])->toBe(ProgressionService::CONTROLE_EN_ATTENTE);

    InscriptionControle::query()->update(['statut' => 'annulee']);
    $o1 = UniteEnseignement::factory()->create(['programme_id' => $s['programme']->id, 'semestre' => 2, 'optionnelle' => true]);
    app(OptionService::class)->creerGroupe($s['programme'], 2, 'Options S2', 1, [$o1->id]);
    expect(app(ProgressionService::class)->evaluer($s['etudiant'], $s['programme'])['statut'])->toBe(ProgressionService::DECISION_EN_ATTENTE);
});
