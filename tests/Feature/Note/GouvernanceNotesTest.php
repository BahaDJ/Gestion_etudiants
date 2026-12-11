<?php

use App\Enums\Role;
use App\Enums\StatutFeuille;
use App\Models\Classe;
use App\Models\FeuilleNotes;
use App\Models\Inscription;
use App\Models\JournalAudit;
use App\Models\Note;
use App\Models\SaisieNote;
use App\Models\User;
use App\Services\CorrectionNoteService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// ------------------------------------------------------------ D-GOV-01 : pas d'auto-décision d'une correction

it('never lets the requester of a correction decide it, whatever the configuration', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    feuilles()->approuver($feuille);
    feuilles()->publier($feuille);

    // Aucun réglage ne peut désactiver la règle.
    config(['scolarite.notes.corrections_double_validation' => false, 'scolarite.corrections.double_validation' => false]);
    $service = app(CorrectionNoteService::class);
    $correction = $service->demander(SaisieNote::query()->where('etudiant_id', $c['etudiants'][0]->id)->sole(), 'note', '15', 'Erreur de report.');

    expect($c['admin']->can('decider', $correction))->toBeFalse()
        ->and(fn () => $service->decider($correction, true))->toThrow(ValidationException::class, 'autre compte')
        ->and(fn () => $service->decider($correction, false, 'Rejet.'))->toThrow(ValidationException::class, 'autre compte');

    $second = User::factory()->admin()->create();
    expect($second->can('decider', $correction))->toBeTrue();
    $this->actingAs($second);
    $service->decider($correction, true);

    expect($correction->fresh()->decidee_par)->toBe($second->id)
        ->and($correction->fresh()->demandee_par)->toBe($c['admin']->id)
        ->and(Note::query()->where('etudiant_id', $c['etudiants'][0]->id)->value('valeur'))->toBe('15.00');
});

// ------------------------------------------------------------ D-GOV-03 : effectif figé à la soumission

it('snapshots the class and active registration of every graded student at submission', function (): void {
    $c = contexteFeuille();
    [$amri] = $c['etudiants'];
    $inscription = Inscription::query()->forceCreate([
        'etudiant_id' => $amri->id, 'annee_universitaire_id' => $c['pm']->unite->programme->annee_universitaire_id,
        'classe_id' => $amri->classe_id, 'programme_id' => $c['pm']->unite->programme_id, 'date_debut' => today()->subMonths(3), 'statut' => 'active',
    ]);

    feuilleSoumise($c);

    $saisie = SaisieNote::query()->where('etudiant_id', $amri->id)->sole();
    expect($saisie->classe_id_soumission)->toBe($amri->classe_id)
        ->and($saisie->inscription_id_soumission)->toBe($inscription->id)
        ->and(SaisieNote::query()->where('etudiant_id', $c['etudiants'][1]->id)->value('inscription_id_soumission'))->toBeNull();
});

it('blocks approval after a class change inside the programme until an administrator confirms it', function (): void {
    $c = contexteFeuille();
    [$amri] = $c['etudiants'];
    $feuille = feuilleSoumise($c);
    $ancienne = $amri->classe_id;
    $nouvelle = Classe::factory()->create(['programme_id' => $c['pm']->unite->programme_id]);
    $amri->update(['classe_id' => $nouvelle->id]);

    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    expect(fn () => feuilles()->approuver($feuille))->toThrow(ValidationException::class, 'Amri')
        ->and(fn () => feuilles()->resoudreEcart($feuille, $amri->id, 'confirmer', ' '))->toThrow(ValidationException::class);

    feuilles()->resoudreEcart($feuille, $amri->id, 'confirmer', 'Changement de groupe interne au programme.');
    feuilles()->approuver($feuille);
    feuilles()->publier($feuille);

    expect(Note::query()->where('etudiant_id', $amri->id)->value('valeur'))->toBe('12.50')
        ->and(JournalAudit::query()->where('action', 'feuille.ecart_resolu')->sole()->details)->toMatchArray([
            'etudiant_id' => $amri->id, 'decision' => 'confirmer',
            'avant' => ['classe_id' => $ancienne, 'inscription_id' => null],
            'apres' => ['classe_id' => $nouvelle->id, 'inscription_id' => null],
        ]);
});

it('never publishes a grade for a student who left the programme after approval; removal sends the sheet back to review', function (): void {
    $c = contexteFeuille();
    [$amri, $benSalah] = $c['etudiants'];
    $feuille = feuilleSoumise($c);
    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    feuilles()->approuver($feuille);

    $amri->update(['classe_id' => Classe::factory()->create()->id]);

    expect(fn () => feuilles()->publier($feuille))->toThrow(ValidationException::class, 'Amri')
        ->and(fn () => feuilles()->resoudreEcart($feuille, $amri->id, 'confirmer', 'Essai.'))->toThrow(ValidationException::class, 'ne suit plus le programme')
        ->and(fn () => feuilles()->resoudreEcart($feuille, $benSalah->id, 'retirer', 'Aucun écart.'))->toThrow(ValidationException::class, 'Aucun écart')
        // Approuvée → en revue n'est pas une revue ordinaire.
        ->and(fn () => feuilles()->prendreEnRevue($feuille))->toThrow(ValidationException::class);

    feuilles()->resoudreEcart($feuille, $amri->id, 'retirer', 'Transfert vers une autre filière.');
    $feuille->refresh();
    expect($feuille->statut)->toBe(StatutFeuille::EnRevue)
        ->and($feuille->approuvee_par)->toBeNull()
        ->and(fn () => feuilles()->publier($feuille))->toThrow(ValidationException::class, 'Transition impossible');

    feuilles()->approuver($feuille);
    feuilles()->publier($feuille);

    expect(Note::query()->where('etudiant_id', $amri->id)->exists())->toBeFalse()
        ->and(SaisieNote::query()->where('etudiant_id', $amri->id)->exists())->toBeFalse()
        ->and(JournalAudit::query()->where('action', 'feuille.statut')->where('details->de', 'approuvee')->where('details->vers', 'en_revue')->exists())->toBeTrue()
        ->and(JournalAudit::query()->where('action', 'feuille.ecart_resolu')->sole()->details['saisie'])->toBe(['statut' => 'note', 'valeur' => '12.50']);
});

it('detects a registration created or closed after submission', function (): void {
    $c = contexteFeuille();
    [$amri] = $c['etudiants'];
    $feuille = feuilleSoumise($c);

    Inscription::query()->forceCreate([
        'etudiant_id' => $amri->id, 'annee_universitaire_id' => $c['pm']->unite->programme->annee_universitaire_id,
        'classe_id' => $amri->classe_id, 'programme_id' => $c['pm']->unite->programme_id, 'date_debut' => today(), 'statut' => 'active',
    ]);

    expect(feuilles()->ecarts($feuille->fresh())->map(fn ($e) => $e['saisie']->etudiant_id)->all())->toBe([$amri->id]);
});

it('reserves discrepancy resolution to academic administration', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $c['etudiants'][0]->update(['classe_id' => Classe::factory()->create(['programme_id' => $c['pm']->unite->programme_id])->id]);
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    $c['pm']->unite->programme->coordinateurs()->attach($coordinateur->id);

    foreach ([$c['enseignant'], $coordinateur] as $compte) {
        expect($compte->fresh()->can('resoudreEcart', $feuille->fresh()))->toBeFalse();
        $this->actingAs($compte->fresh());
        Livewire::test('pages::feuilles.show', ['feuille' => $feuille])->assertSee('Effectif modifié')->call('ouvrirEcart', $c['etudiants'][0]->id)->assertForbidden();
    }

    $this->actingAs($c['admin']);
    Livewire::test('pages::feuilles.show', ['feuille' => $feuille])
        ->call('ouvrirEcart', $c['etudiants'][0]->id)
        ->set('decision_ecart', 'confirmer')->set('motif_ecart', 'Changement de groupe.')
        ->call('resoudreEcart')->assertHasNoErrors()
        ->assertDontSee('Effectif modifié');

    expect(FeuilleNotes::query()->find($feuille->id)->statut)->toBe(StatutFeuille::Soumise);
});
