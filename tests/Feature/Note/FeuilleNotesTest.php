<?php

use App\Enums\Role;
use App\Enums\StatutFeuille;
use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\JournalAudit;
use App\Models\Note;
use App\Models\Programme;
use App\Models\SaisieNote;
use App\Services\NoteService;
use App\Services\ResultatEtudiantService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

it('runs the whole lifecycle and only publication writes official grades', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);

    expect($feuille->statut)->toBe(StatutFeuille::Soumise)
        ->and($feuille->soumise_par)->toBe($c['enseignant']->id)
        ->and(Note::query()->count())->toBe(0);

    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    feuilles()->approuver($feuille);
    expect(Note::query()->count())->toBe(0);

    feuilles()->publier($feuille);
    $officielle = Note::query()->sole();
    expect($officielle->valeur)->toBe('12.50')
        ->and($officielle->feuille_notes_id)->toBe($feuille->id)
        ->and($officielle->etudiant_id)->toBe($c['etudiants'][0]->id)
        ->and($officielle->type)->toBe(TypeNote::DS);

    // L'absent n'est pas un zéro : aucune note officielle, la moyenne existante n'en tient pas compte.
    expect(app(ResultatEtudiantService::class)->pour($c['etudiants'][1])['moyenne_generale'] ?? null)->toBeNull();

    feuilles()->verrouiller($feuille);
    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Verrouillee)
        ->and(JournalAudit::query()->where('action', 'feuille.statut')->count())->toBe(5);
});

it('validates the whole draft at once and keeps nothing on error', function (): void {
    $c = contexteFeuille();
    $this->actingAs($c['enseignant']);
    $feuille = feuilles()->creer($c['pm'], TypeNote::EXAMEN, 'Examen principal');
    $etranger = Etudiant::factory()->create();

    expect(fn () => feuilles()->enregistrerSaisies($feuille, [
        $c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '15'],
        $c['etudiants'][1]->id => ['statut' => 'note', 'valeur' => '20.5'],
    ]))->toThrow(ValidationException::class);
    expect(SaisieNote::query()->count())->toBe(0);

    foreach (['-1', '12.345', 'abc', ''] as $invalide) {
        expect(fn () => feuilles()->enregistrerSaisies($feuille, [$c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => $invalide]]))
            ->toThrow(ValidationException::class);
    }

    expect(fn () => feuilles()->enregistrerSaisies($feuille, [$etranger->id => ['statut' => 'note', 'valeur' => '10']]))->toThrow(ValidationException::class);

    // Valeurs limites, dispense sans valeur, puis effacement d'une saisie (« non saisie », pas zéro).
    feuilles()->enregistrerSaisies($feuille, [$c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '0'], $c['etudiants'][1]->id => ['statut' => 'dispense', 'valeur' => '']]);
    feuilles()->enregistrerSaisies($feuille, [$c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '20']]);
    expect(feuilles()->decompte($feuille))->toMatchArray(['notes' => 1, 'dispenses' => 1, 'manquantes' => 0]);

    feuilles()->enregistrerSaisies($feuille, [$c['etudiants'][1]->id => ['statut' => '', 'valeur' => '']]);
    expect(feuilles()->decompte($feuille)['manquantes'])->toBe(1);
});

it('refuses an incomplete sheet or an unverified evaluation configuration at submission', function (): void {
    $c = contexteFeuille();
    $this->actingAs($c['enseignant']);
    $feuille = feuilles()->creer($c['pm'], TypeNote::DS, 'DS 1');
    feuilles()->enregistrerSaisies($feuille, [$c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '10']]);

    expect(fn () => feuilles()->soumettre($feuille))->toThrow(ValidationException::class, 'sans saisie');

    $sans = contexteFeuille(ponderationsVerifiees: false);
    $this->actingAs($sans['enseignant']);
    $autre = feuilles()->creer($sans['pm'], TypeNote::DS, 'DS 1');
    feuilles()->enregistrerSaisies($autre, collect($sans['etudiants'])->mapWithKeys(fn ($e) => [$e->id => ['statut' => 'note', 'valeur' => '10']])->all());

    expect(fn () => feuilles()->soumettre($autre))->toThrow(ValidationException::class, 'pondérations');
    expect($autre->fresh()->statut)->toBe(StatutFeuille::Brouillon);
});

it('refuses every transition that skips a step', function (): void {
    $c = contexteFeuille();
    $this->actingAs($c['enseignant']);
    $feuille = feuilles()->creer($c['pm'], TypeNote::TP, 'TP 1');

    $this->actingAs($c['admin']);
    foreach (['approuver', 'publier', 'verrouiller', 'prendreEnRevue'] as $saut) {
        expect(fn () => feuilles()->{$saut}($feuille))->toThrow(ValidationException::class, 'Transition impossible');
    }

    $soumise = feuilleSoumise($c + ['pm' => $c['pm']]);
    $this->actingAs($c['admin']);
    expect(fn () => feuilles()->approuver($soumise))->toThrow(ValidationException::class, 'Transition impossible')
        ->and(fn () => feuilles()->publier($soumise))->toThrow(ValidationException::class);
});

it('returns a sheet with a reason, keeps the history, and lets the teacher edit and resubmit', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $this->actingAs($c['admin']);

    expect(fn () => feuilles()->renvoyer($feuille, '  '))->toThrow(ValidationException::class);
    feuilles()->renvoyer($feuille, 'Vérifier la note de Amri.');
    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Brouillon)
        ->and($feuille->fresh()->motif_renvoi)->toBe('Vérifier la note de Amri.');

    $this->actingAs($c['enseignant']);
    feuilles()->enregistrerSaisies($feuille, [$c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '13']]);
    feuilles()->soumettre($feuille);

    expect($feuille->fresh()->statut)->toBe(StatutFeuille::Soumise)
        ->and($feuille->fresh()->motif_renvoi)->toBeNull()
        ->and(JournalAudit::query()->where('action', 'feuille.statut')->where('details->motif', 'Vérifier la note de Amri.')->exists())->toBeTrue();
});

it('never lets the author of a submission approve it', function (): void {
    $c = contexteFeuille();
    // Un administrateur académique qui est aussi l'enseignant de la matière.
    DB::table('user_roles')->insert(['user_id' => $c['enseignant']->id, 'role' => Role::AdminAcademique->value]);
    $feuille = feuilleSoumise($c);
    $this->actingAs($c['enseignant']->fresh());

    expect($c['enseignant']->fresh()->can('reviser', $feuille))->toBeFalse()
        ->and($c['enseignant']->fresh()->can('approuver', $feuille))->toBeFalse();

    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    $this->actingAs($c['enseignant']->fresh());
    expect(fn () => feuilles()->approuver($feuille))->toThrow(ValidationException::class, 'ne peut pas l\'approuver');
});

it('blocks ordinary edits of published grades and keeps drafts out of every average', function (): void {
    $c = contexteFeuille();
    $this->actingAs($c['enseignant']);
    $brouillon = feuilles()->creer($c['pm'], TypeNote::DS, 'DS brouillon');
    feuilles()->enregistrerSaisies($brouillon, [$c['etudiants'][0]->id => ['statut' => 'note', 'valeur' => '2']]);
    expect(app(ResultatEtudiantService::class)->pour($c['etudiants'][0])['moyenne_generale'] ?? null)->toBeNull();

    $feuille = feuilleSoumise($c);
    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    feuilles()->approuver($feuille);
    feuilles()->publier($feuille);
    $officielle = Note::query()->where('feuille_notes_id', $feuille->id)->sole();

    expect(fn () => app(NoteService::class)->modifier($officielle, ['valeur' => '19']))->toThrow(ValidationException::class, 'correction')
        ->and(fn () => app(NoteService::class)->supprimer($officielle))->toThrow(ValidationException::class)
        ->and($officielle->fresh()->valeur)->toBe('12.50');

    $this->putJson(route('api.notes.update', $officielle), ['valeur' => 19, 'type' => 'DS'])->assertForbidden();
    $this->deleteJson(route('api.notes.destroy', $officielle))->assertForbidden();
});

it('publishes all or nothing', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);
    $this->actingAs($c['admin']);
    feuilles()->prendreEnRevue($feuille);
    feuilles()->approuver($feuille);

    // L'étudiant noté change de classe (hors programme) : la publication échoue en entier.
    $c['etudiants'][0]->update(['classe_id' => Classe::factory()->create()->id]);

    expect(fn () => feuilles()->publier($feuille))->toThrow(ValidationException::class, 'Amri');
    expect(Note::query()->count())->toBe(0)
        ->and($feuille->fresh()->statut)->toBe(StatutFeuille::Approuvee);
});

it('serialises concurrent transitions: a sheet is submitted only once', function (): void {
    $c = contexteFeuille();
    $feuille = feuilleSoumise($c);

    // Seconde soumission avec un objet périmé (statut encore « brouillon » en mémoire) : l'état relu sous verrou l'emporte.
    $perime = FeuilleNotes::query()->find($feuille->id);
    $perime->statut = StatutFeuille::Brouillon;

    expect(fn () => feuilles()->soumettre($perime))->toThrow(ValidationException::class, 'Transition impossible');
    expect(JournalAudit::query()->where('action', 'feuille.statut')->count())->toBe(1);
});

it('refuses duplicate sheets and sheets on a programme that is not validated', function (): void {
    $c = contexteFeuille();
    $this->actingAs($c['enseignant']);
    feuilles()->creer($c['pm'], TypeNote::DS, 'DS 1');

    expect(fn () => feuilles()->creer($c['pm'], TypeNote::DS, 'ds 1'))->toThrow(ValidationException::class, 'déjà')
        ->and(feuilles()->creer($c['pm'], TypeNote::DS, 'DS 2')->exists)->toBeTrue();

    $c['pm']->unite->programme->forceFill(['statut' => 'brouillon'])->save();
    expect(fn () => feuilles()->creer($c['pm']->fresh(), TypeNote::TP, 'TP 1'))->toThrow(ValidationException::class, 'validé');
});
