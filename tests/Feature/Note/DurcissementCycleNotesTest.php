<?php

use App\Enums\Role;
use App\Enums\StatutFeuille;
use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\JournalAudit;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\SaisieNote;
use App\Models\User;
use App\Services\NoteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @param  array<string, mixed>  $c
 */
function feuilleApprouvee(array $c): FeuilleNotes
{
    $feuille = feuilleSoumise($c);
    test()->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);

    return feuilles()->approuver($feuille);
}

// ------------------------------------------------------------ Écritures hors cycle

it('refuses a direct NoteService write unless it reproduces an approved entry being published', function (): void {
    $c = contexteFeuille();
    [$amri, $benSalah] = $c['etudiants'];
    $service = app(NoteService::class);

    // Feuille dans chaque état autre qu'« approuvée » : refus, même avec une saisie identique.
    foreach ([StatutFeuille::Brouillon, StatutFeuille::Soumise, StatutFeuille::EnRevue, StatutFeuille::Publiee, StatutFeuille::Verrouillee] as $statut) {
        $feuille = FeuilleNotes::query()->forceCreate(['programme_matiere_id' => $c['pm']->id, 'type' => 'DS', 'libelle' => 'F '.$statut->value, 'statut' => $statut]);
        SaisieNote::query()->forceCreate(['feuille_notes_id' => $feuille->id, 'etudiant_id' => $amri->id, 'statut' => 'note', 'valeur' => '10.00']);

        expect(fn () => $service->enregistrer($amri, $c['pm'], '10', TypeNote::DS, $feuille))->toThrow(ValidationException::class, 'feuille de notes approuvée');
    }

    // Feuille approuvée : valeur différente de la saisie, étudiant sans saisie, absent, autre type.
    $feuille = feuilleApprouvee($c);
    expect(fn () => $service->enregistrer($amri, $c['pm'], '19', TypeNote::DS, $feuille))->toThrow(ValidationException::class, 'aucune saisie approuvée')
        ->and(fn () => $service->enregistrer($benSalah, $c['pm'], '0', TypeNote::DS, $feuille))->toThrow(ValidationException::class, 'aucune saisie approuvée')
        ->and(fn () => $service->enregistrer($amri, $c['pm'], '12.5', TypeNote::EXAMEN, $feuille))->toThrow(ValidationException::class, 'feuille de notes approuvée');

    expect(Note::query()->count())->toBe(0);
});

it('keeps every program-subject grade out of direct management, published or not', function (): void {
    $c = contexteFeuille();
    $this->actingAs($c['admin']);
    // Note de programme antérieure au cycle (sans feuille), puis note publiée.
    $ancienne = Note::factory()->pourProgrammeMatiere($c['pm'])->create(['etudiant_id' => $c['etudiants'][0]->id, 'valeur' => 10]);
    $publiee = feuilles()->publier(feuilleApprouvee($c));
    $officielle = Note::query()->where('feuille_notes_id', $publiee->id)->sole();
    $this->actingAs($c['admin']);

    foreach ([$ancienne, $officielle] as $note) {
        expect(fn () => app(NoteService::class)->modifier($note, ['valeur' => '20']))->toThrow(ValidationException::class)
            ->and(fn () => app(NoteService::class)->supprimer($note))->toThrow(ValidationException::class);
        $this->patchJson(route('api.notes.update', $note), ['valeur' => 20])->assertForbidden();
        $this->deleteJson(route('api.notes.destroy', $note))->assertForbidden();
    }

    expect($ancienne->fresh()->valeur)->toBe('10.00')->and($officielle->fresh()->valeur)->toBe('12.50');
    $this->postJson(route('api.notes.store'), ['etudiant_id' => $c['etudiants'][1]->id, 'programme_matiere_id' => $c['pm']->id, 'type' => 'DS', 'valeur' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors('programme_matiere_id');
});

it('journals every direct write of the historical path', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $etudiant = Etudiant::factory()->create();
    $matiere = Matiere::factory()->create();

    $id = $this->postJson(route('api.notes.store'), ['etudiant_id' => $etudiant->id, 'matiere_id' => $matiere->id, 'type' => 'DS', 'valeur' => 7])->assertCreated()->json('data.id');
    $this->patchJson(route('api.notes.update', $id), ['valeur' => 8])->assertOk();
    $this->deleteJson(route('api.notes.destroy', $id))->assertNoContent();

    expect(JournalAudit::query()->where('cible_type', 'notes')->where('cible_id', $id)->orderBy('id')->pluck('action')->all())
        ->toBe(['note.creee', 'note.modifiee', 'note.supprimee']);
});

// ------------------------------------------------------------ Intégrité et concurrence

it('never stores two official grades for one student and sheet', function (): void {
    $c = contexteFeuille();
    $feuille = feuilles()->publier(feuilleApprouvee($c));
    $note = Note::query()->where('feuille_notes_id', $feuille->id)->sole();

    expect(sqlState(fn () => DB::table('notes')->insert([
        'etudiant_id' => $note->etudiant_id, 'matiere_id' => $note->matiere_id, 'programme_matiere_id' => $note->programme_matiere_id,
        'feuille_notes_id' => $feuille->id, 'valeur' => 15, 'type' => 'DS', 'created_at' => now(), 'updated_at' => now(),
    ])))->toBe('23505');

    // Seconde publication (double clic, deux onglets) : refusée, aucune note de plus.
    expect(fn () => feuilles()->publier($feuille))->toThrow(ValidationException::class, 'Transition impossible')
        ->and(Note::query()->where('feuille_notes_id', $feuille->id)->count())->toBe(1);
});

it('lets only one of two concurrent approvals or publications through', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);

    $perime = FeuilleNotes::query()->find($feuille->id);
    feuilles()->approuver($feuille);
    expect(fn () => feuilles()->approuver($perime))->toThrow(ValidationException::class, 'Transition impossible');

    $perime = FeuilleNotes::query()->find($feuille->id);
    feuilles()->publier($feuille);
    expect(fn () => feuilles()->publier($perime))->toThrow(ValidationException::class, 'Transition impossible')
        ->and(Note::query()->count())->toBe(1)
        ->and(JournalAudit::query()->where('action', 'feuille.statut')->where('details->vers', 'approuvee')->count())->toBe(1)
        ->and(JournalAudit::query()->where('action', 'feuille.statut')->where('details->vers', 'publiee')->count())->toBe(1);
});

it('freezes a locked sheet', function (): void {
    $c = contexteFeuille();
    $feuille = feuilles()->verrouiller(feuilles()->publier(feuilleApprouvee($c)));
    $avant = SaisieNote::query()->orderBy('id')->get(['statut', 'valeur'])->toArray();

    expect(fn () => feuilles()->enregistrerSaisies($feuille, [$c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '20']]))->toThrow(ValidationException::class)
        ->and(fn () => feuilles()->renvoyer($feuille, 'Revoir.'))->toThrow(ValidationException::class)
        ->and(fn () => feuilles()->publier($feuille))->toThrow(ValidationException::class)
        ->and(fn () => feuilles()->supprimer($feuille))->toThrow(ValidationException::class)
        ->and(SaisieNote::query()->orderBy('id')->get(['statut', 'valeur'])->toArray())->toBe($avant)
        ->and($c['enseignant']->fresh()->can('saisir', $feuille->fresh()))->toBeFalse()
        ->and($c['enseignant']->fresh()->can('demanderCorrection', $feuille->fresh()))->toBeFalse();
});

it('keeps absent and exempt distinct from zero, and missing distinct from both', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleApprouvee($c);
    $absent = SaisieNote::query()->where('statut', 'absent')->sole();

    expect($absent->valeur)->toBeNull()
        ->and(sqlState(fn () => DB::table('saisies_notes')->where('id', $absent->id)->update(['valeur' => 0])))->toBe('23514')
        ->and(sqlState(fn () => DB::table('saisies_notes')->insert(['feuille_notes_id' => $feuille->id, 'etudiant_id' => Etudiant::factory()->create()->id, 'statut' => 'note', 'valeur' => null, 'created_at' => now(), 'updated_at' => now()])))->toBe('23514');

    feuilles()->publier($feuille);
    expect(Note::query()->where('etudiant_id', $absent->etudiant_id)->exists())->toBeFalse();

    // Une ligne effacée redevient « non saisie » et bloque la soumission ; jamais un zéro implicite.
    $this->actingAs($c['enseignant']);
    $autre = feuilles()->creer($c['pm'], TypeNote::TP, 'TP 1');
    feuilles()->enregistrerSaisies($autre, [$c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '0']]);
    expect(feuilles()->decompte($autre))->toMatchArray(['notes' => 1, 'manquantes' => 1])
        ->and(fn () => feuilles()->soumettre($autre))->toThrow(ValidationException::class, 'sans saisie');
});

// ------------------------------------------------------------ Effectif

it('blocks submission and approval while a sheet holds entries of students who left the programme', function (): void {
    $c = contexteFeuille();
    [$amri, $benSalah] = $c['etudiants'];
    $this->actingAs($c['enseignant']);
    $feuille = feuilles()->creer($c['pm'], TypeNote::DS, 'DS 1');
    feuilles()->enregistrerSaisies($feuille, [$amri->id => ['statut' => 'note', 'valeur' => '10'], $benSalah->id => ['statut' => 'note', 'valeur' => '11']]);

    $benSalah->update(['classe_id' => Classe::factory()->create()->id]);
    expect(feuilles()->horsEffectif($feuille)->pluck('etudiant_id')->all())->toBe([$benSalah->id])
        ->and(fn () => feuilles()->soumettre($feuille))->toThrow(ValidationException::class, 'Ben Salah')
        // Hors effectif : retrait seulement, jamais une nouvelle valeur.
        ->and(fn () => feuilles()->enregistrerSaisies($feuille, [$benSalah->id => ['statut' => 'note', 'valeur' => '12']]))->toThrow(ValidationException::class);

    feuilles()->enregistrerSaisies($feuille, [$benSalah->id => ['statut' => '', 'valeur' => '']]);
    feuilles()->soumettre($feuille);

    // L'étudiant sort pendant la revue : l'approbation est refusée, le relecteur peut renvoyer la feuille.
    $amri->update(['classe_id' => Classe::factory()->create()->id]);
    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    expect(fn () => feuilles()->approuver($feuille))->toThrow(ValidationException::class, 'Amri');
    feuilles()->renvoyer($feuille, 'Amri a changé de classe.');
    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Brouillon);
});

// ------------------------------------------------------------ Matrice d'autorisation

it('applies the grade-sheet permission matrix to every role', function (): void {
    $c = contexteFeuille();
    $pm = $c['pm'];
    $enseignant = $c['enseignant'];
    $programme = $pm->unite->programme;

    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    $programme->coordinateurs()->attach($coordinateur->id);
    $ancienEnseignant = contexteFeuille()['enseignant'];
    $ancienEnseignant->enseignant->affectations()->update(['programme_matiere_id' => $pm->id, 'date_debut' => today()->subYear(), 'date_fin' => today()->subMonths(2)]);

    $comptes = [
        'super_admin' => User::factory()->avecRoles(Role::SuperAdmin)->create(),
        'admin_academique' => $c['admin'],
        'scolarite' => User::factory()->avecRoles(Role::Scolarite)->create(),
        'coordinateur' => $coordinateur,
        'autre_coordinateur' => User::factory()->avecRoles(Role::Coordinateur)->create(),
        'enseignant' => $enseignant,
        'ancien_enseignant' => $ancienEnseignant->fresh(),
        'autre_enseignant' => contexteFeuille()['enseignant'],
        'etudiant' => User::factory()->etudiant()->create(),
    ];

    $feuille = fn (StatutFeuille $s) => FeuilleNotes::query()->forceCreate(['programme_matiere_id' => $pm->id, 'type' => 'DS', 'libelle' => 'M '.$s->value, 'statut' => $s, 'soumise_par' => $s === StatutFeuille::Brouillon ? null : $enseignant->id]);
    $f = collect(StatutFeuille::cases())->mapWithKeys(fn (StatutFeuille $s) => [$s->value => $feuille($s)]);

    // [voir, créer, saisir (brouillon), réviser (soumise), approuver (en revue), publier, verrouiller, demander correction (publiée)]
    $attendu = [
        'super_admin' => [0, 0, 0, 0, 0, 0, 0, 0],
        'admin_academique' => [1, 0, 0, 1, 1, 1, 1, 1],
        'scolarite' => [0, 0, 0, 0, 0, 0, 0, 0], // D-GOV-02 : circuit interne invisible ; feuilles officielles seulement (vérifié ci-dessous)
        'coordinateur' => [1, 0, 0, 1, 0, 0, 0, 0],
        'autre_coordinateur' => [0, 0, 0, 0, 0, 0, 0, 0],
        'enseignant' => [1, 1, 1, 0, 0, 0, 0, 1],
        'ancien_enseignant' => [1, 0, 0, 0, 0, 0, 0, 1],
        'autre_enseignant' => [0, 0, 0, 0, 0, 0, 0, 0],
        'etudiant' => [0, 0, 0, 0, 0, 0, 0, 0],
    ];

    foreach ($comptes as $role => $compte) {
        $obtenu = [
            $compte->can('view', $f['soumise']),
            $compte->can('create', [FeuilleNotes::class, $pm]),
            $compte->can('saisir', $f['brouillon']),
            $compte->can('reviser', $f['soumise']),
            $compte->can('approuver', $f['en_revue']),
            $compte->can('publier', $f['approuvee']),
            $compte->can('verrouiller', $f['publiee']),
            $compte->can('demanderCorrection', $f['publiee']),
        ];

        expect(array_map(fn (bool $b) => (int) $b, $obtenu))->toBe($attendu[$role], "Rôle {$role}");

        // Page : même verdict que « voir », appliqué côté serveur.
        $this->actingAs($compte)->get(route('feuilles.show', $f['soumise']))->assertStatus($attendu[$role][0] === 1 ? 200 : 403);
    }

    expect($comptes['scolarite']->can('view', $f['publiee']))->toBeTrue()->and($comptes['scolarite']->can('view', $f['verrouillee']))->toBeTrue()
        ->and($comptes['scolarite']->can('voirCircuit', $f['publiee']))->toBeFalse()->and($comptes['scolarite']->can('voirCorrections', $f['publiee']))->toBeFalse()
        ->and($comptes['enseignant']->can('voirCorrections', $f['publiee']))->toBeTrue()->and($comptes['coordinateur']->can('voirCorrections', $f['publiee']))->toBeFalse();

    // L'administrateur qui a soumis ne révise ni n'approuve sa propre feuille.
    $propre = FeuilleNotes::query()->forceCreate(['programme_matiere_id' => $pm->id, 'type' => 'TP', 'libelle' => 'Propre', 'statut' => StatutFeuille::EnRevue, 'soumise_par' => $c['admin']->id]);
    expect($c['admin']->can('approuver', $propre))->toBeFalse()->and($c['admin']->can('reviser', $propre))->toBeFalse();
});
