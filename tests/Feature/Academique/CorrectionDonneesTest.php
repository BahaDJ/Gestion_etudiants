<?php

use App\Enums\Niveau;
use App\Enums\Role;
use App\Enums\StatutCorrection;
use App\Enums\StatutDonnees;
use App\Enums\StatutProgramme;
use App\Models\AnneeUniversitaire;
use App\Models\CorrectionDonnees;
use App\Models\Etudiant;
use App\Models\JournalAudit;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\CorrectionDonneesService;
use App\Services\EditionProgrammeService;
use App\Services\Import\ImportProgrammeOfficielService;
use App\Services\ProgrammeService;
use App\Services\RoleService;
use App\Support\ChampsCorrigeables;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

function corrService(): CorrectionDonneesService
{
    return app(CorrectionDonneesService::class);
}

/**
 * Brouillon importé : une UE « à confirmer » (coefficient absent) et un ECUE « à confirmer » (coefficient absent).
 *
 * @return array{0: Programme, 1: UniteEnseignement, 2: ProgrammeMatiere}
 */
function corrBrouillon(StatutProgramme $statut = StatutProgramme::Brouillon): array
{
    $programme = Programme::factory()->create(['statut' => $statut, 'niveau' => Niveau::L1]);
    $unite = UniteEnseignement::factory()->create([
        'programme_id' => $programme->id, 'code' => 'UEF110', 'semestre' => 1, 'coefficient' => null,
        'statut_donnees' => StatutDonnees::AConfirmer, 'anomalies' => ['COEFFICIENT_UE_ABSENT'],
        'source_document' => 'fiche.pdf', 'source_section' => 'Fiche UE UEF110 §6.2',
    ]);
    $unite->forceFill(['valeurs_importees' => ChampsCorrigeables::instantane($unite)])->save();
    $ecue = ProgrammeMatiere::factory()->create([
        'unite_enseignement_id' => $unite->id, 'ordre' => 1, 'code_ecue' => 'ECUEF111', 'coefficient' => null,
        'statut_donnees' => StatutDonnees::AConfirmer, 'anomalies' => ['COEFFICIENT_ECUE_ABSENT'],
    ]);
    $ecue->forceFill(['valeurs_importees' => ChampsCorrigeables::instantane($ecue)])->save();

    return [$programme, $unite, $ecue];
}

/**
 * @param  array<string, mixed>  $surcharge
 */
function corrProposer(Programme $programme, UniteEnseignement|ProgrammeMatiere $cible, array $surcharge = []): CorrectionDonnees
{
    return corrService()->proposer($programme, $surcharge + [
        'cible_type' => $cible instanceof UniteEnseignement ? 'unite' : 'ecue',
        'cible_id' => $cible->id,
        'champ' => 'coefficient',
        'valeur_proposee' => '2',
        'motif' => 'Coefficient lu dans le tableau §6.2 de la fiche.',
        'anomalie' => $cible instanceof UniteEnseignement ? 'COEFFICIENT_UE_ABSENT' : 'COEFFICIENT_ECUE_ABSENT',
    ]);
}

function corrJusquA(CorrectionDonnees $correction, StatutCorrection $statut): CorrectionDonnees
{
    if ($statut === StatutCorrection::Proposee) {
        return $correction;
    }

    $correction = corrService()->soumettre($correction);

    return $statut === StatutCorrection::EnRevue ? $correction : corrService()->approuver($correction);
}

function corrActions(CorrectionDonnees $correction): array
{
    return JournalAudit::query()->where('cible_type', 'corrections_donnees')->where('cible_id', $correction->id)->orderBy('id')->pluck('action')->all();
}

beforeEach(fn () => $this->actingAs(User::factory()->admin()->create()));

// ---------------------------------------------------------------- Proposition

it('records a proposal with the observed value, the author and the journal, without touching the data', function (): void {
    [$programme, $unite] = corrBrouillon();

    $correction = corrProposer($programme, $unite, ['reference_source' => 'Fiche UE, §6.2']);

    expect($correction->statut)->toBe(StatutCorrection::Proposee)
        ->and($correction->valeur_initiale)->toBeNull()
        ->and($correction->valeur_proposee)->toBe('2.00')
        ->and($correction->propose_par)->toBe(auth()->id())
        ->and($correction->cible_libelle)->toContain('UEF110')
        ->and($correction->reference_source)->toBe('Fiche UE, §6.2')
        ->and($unite->fresh()->coefficient)->toBeNull()
        ->and(corrActions($correction))->toBe(['correction.proposee']);
});

it('refuses invalid targets, fields, values and reasons', function (array $surcharge, string $erreur): void {
    [$programme, $unite] = corrBrouillon();

    expect(fn () => corrProposer($programme, $unite, $surcharge))->toThrow(ValidationException::class);

    try {
        corrProposer($programme, $unite, $surcharge);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($erreur);
    }

    expect(CorrectionDonnees::query()->count())->toBe(0);
})->with([
    'field of another entity type' => [['champ' => 'heures_td', 'anomalie' => null], 'champ'],
    'unknown field' => [['champ' => 'optionnelle', 'anomalie' => null], 'champ'],
    'field not concerned by the anomaly' => [['champ' => 'credits'], 'champ'],
    'coefficient zero' => [['valeur_proposee' => '0'], 'valeur_proposee'],
    'three decimals' => [['valeur_proposee' => '1.255'], 'valeur_proposee'],
    'missing reason' => [['motif' => ''], 'motif'],
    'blank reason' => [['motif' => '   '], 'motif'],
    'unknown anomaly code' => [['anomalie' => 'INVENTEE'], 'anomalie'],
    'empty required code' => [['champ' => 'code', 'valeur_proposee' => '', 'anomalie' => null], 'valeur_proposee'],
]);

it('refuses a forged target belonging to another programme', function (): void {
    [$programme] = corrBrouillon();
    [, $autreUnite] = corrBrouillon();

    expect(fn () => corrProposer($programme, $autreUnite))->toThrow(HttpException::class);
    expect(CorrectionDonnees::query()->count())->toBe(0);
});

it('refuses proposals on programmes that are not drafts or to be corrected', function (StatutProgramme $statut): void {
    [$programme, $unite] = corrBrouillon($statut);

    expect(fn () => corrProposer($programme, $unite))->toThrow(ValidationException::class);
})->with([StatutProgramme::EnRevue, StatutProgramme::Approuve, StatutProgramme::Valide, StatutProgramme::Archive]);

it('accepts a confirmation of the current value and a proposal on a programme to be corrected', function (): void {
    [$programme, , $ecue] = corrBrouillon(StatutProgramme::ACorriger);

    $correction = corrProposer($programme, $ecue, ['valeur_proposee' => null, 'motif' => 'La fiche ne donne pas de coefficient : absence confirmée.']);

    expect($correction->valeur_initiale)->toBeNull()->and($correction->valeur_proposee)->toBeNull();
});

it('allows only one open correction per field, and a new one once the first is closed', function (): void {
    [$programme, $unite] = corrBrouillon();
    $premiere = corrProposer($programme, $unite);

    expect(fn () => corrProposer($programme, $unite, ['valeur_proposee' => '3']))->toThrow(ValidationException::class);

    corrService()->rejeter(corrService()->soumettre($premiere), 'Valeur non lisible dans la fiche.');

    expect(corrProposer($programme, $unite, ['valeur_proposee' => '3'])->statut)->toBe(StatutCorrection::Proposee);
});

// ---------------------------------------------------------------- Cycle de vie

it('applies an approved correction through the editor, keeps the imported value and marks the data verified', function (): void {
    [$programme, $unite] = corrBrouillon();
    $importees = $unite->fresh()->valeurs_importees;

    $correction = corrService()->appliquer(corrJusquA(corrProposer($programme, $unite), StatutCorrection::Approuvee));
    $unite->refresh();

    expect($correction->statut)->toBe(StatutCorrection::Appliquee)
        ->and($correction->applique_par)->toBe(auth()->id())
        ->and($correction->applique_le)->not->toBeNull()
        ->and($correction->revise_par)->toBe(auth()->id())
        ->and($unite->coefficient)->toBe('2.00')
        ->and($unite->statut_donnees)->toBe(StatutDonnees::Verifie)
        ->and($unite->anomalies)->toBe(['COEFFICIENT_UE_ABSENT'])
        ->and($unite->valeurs_importees)->toBe($importees)
        ->and($unite->valeurs_importees['coefficient'])->toBeNull()
        ->and(corrActions($correction))->toBe(['correction.proposee', 'correction.soumise', 'correction.approuvee', 'correction.appliquee']);

    $programmeJournal = JournalAudit::query()->where('cible_type', 'programmes')->where('cible_id', $programme->id)->pluck('action')->all();
    expect($programmeJournal)->toBe(['programme.unite_modifiee', 'programme.correction_appliquee']);

    $details = JournalAudit::query()->where('action', 'correction.appliquee')->firstOrFail()->details;
    expect($details)->toMatchArray(['avant' => null, 'apres' => '2.00', 'champ' => 'coefficient', 'statut_donnees_verifie' => true]);
});

it('applies a confirmation without changing the value', function (): void {
    [$programme, , $ecue] = corrBrouillon();

    $correction = corrService()->appliquer(corrJusquA(corrProposer($programme, $ecue, ['valeur_proposee' => null]), StatutCorrection::Approuvee));

    expect($correction->statut)->toBe(StatutCorrection::Appliquee)
        ->and($ecue->fresh()->coefficient)->toBeNull()
        ->and($ecue->fresh()->statut_donnees)->toBe(StatutDonnees::Verifie);
});

it('keeps the data « à confirmer » while another value anomaly or an institutional decision remains', function (): void {
    [$programme, $unite, $ecue] = corrBrouillon();
    $unite->update(['anomalies' => ['COEFFICIENT_UE_ABSENT', 'UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE']]);
    $ecue->update(['anomalies' => ['COEFFICIENT_ECUE_ABSENT', 'HEURES_TD_TP_ILLISIBLES']]);

    corrService()->appliquer(corrJusquA(corrProposer($programme, $unite), StatutCorrection::Approuvee));
    corrService()->appliquer(corrJusquA(corrProposer($programme, $ecue), StatutCorrection::Approuvee));

    expect($unite->fresh()->statut_donnees)->toBe(StatutDonnees::AConfirmer)
        ->and($ecue->fresh()->statut_donnees)->toBe(StatutDonnees::AConfirmer);

    foreach (['heures_td', 'heures_tp'] as $champ) {
        corrService()->appliquer(corrJusquA(corrProposer($programme, $ecue, ['champ' => $champ, 'valeur_proposee' => '10.5', 'anomalie' => 'HEURES_TD_TP_ILLISIBLES']), StatutCorrection::Approuvee));
    }

    expect($ecue->fresh()->statut_donnees)->toBe(StatutDonnees::Verifie)
        ->and($ecue->fresh()->heures_tp)->toBe('10.50');
});

it('enforces the transition map', function (): void {
    [$programme, $unite] = corrBrouillon();
    $correction = corrProposer($programme, $unite);

    expect(fn () => corrService()->approuver($correction))->toThrow(ValidationException::class)
        ->and(fn () => corrService()->appliquer($correction))->toThrow(ValidationException::class);

    $correction = corrService()->appliquer(corrJusquA($correction, StatutCorrection::Approuvee));

    expect(fn () => corrService()->appliquer($correction))->toThrow(ValidationException::class, 'déjà été appliquée')
        ->and(fn () => corrService()->annuler($correction))->toThrow(ValidationException::class)
        ->and(fn () => corrService()->rejeter($correction, 'Trop tard'))->toThrow(ValidationException::class)
        ->and(CorrectionDonnees::query()->find($correction->id)->statut)->toBe(StatutCorrection::Appliquee);
});

it('requires a reason to reject and keeps rejected and cancelled corrections', function (): void {
    [$programme, $unite, $ecue] = corrBrouillon();
    $correction = corrJusquA(corrProposer($programme, $unite), StatutCorrection::EnRevue);

    expect(fn () => corrService()->rejeter($correction, '  '))->toThrow(ValidationException::class);

    $rejetee = corrService()->rejeter($correction, 'La fiche indique 3.');
    $annulee = corrService()->annuler(corrProposer($programme, $ecue), 'Erreur de saisie.');

    expect($rejetee->statut)->toBe(StatutCorrection::Rejetee)
        ->and($rejetee->motif_decision)->toBe('La fiche indique 3.')
        ->and($rejetee->decide_le)->not->toBeNull()
        ->and($annulee->statut)->toBe(StatutCorrection::Annulee)
        ->and(CorrectionDonnees::query()->count())->toBe(2)
        ->and($unite->fresh()->coefficient)->toBeNull();
});

it('refuses self-approval when double validation is required, and accepts another reviewer', function (): void {
    config(['scolarite.corrections.double_validation' => true]);
    [$programme, $unite] = corrBrouillon();
    $correction = corrJusquA(corrProposer($programme, $unite), StatutCorrection::EnRevue);

    expect(fn () => corrService()->approuver($correction))->toThrow(ValidationException::class, 'double validation')
        ->and(fn () => corrService()->rejeter($correction, 'Non'))->toThrow(ValidationException::class, 'double validation');

    $this->actingAs($reviseur = User::factory()->admin()->create());

    expect(corrService()->approuver($correction)->revise_par)->toBe($reviseur->id);
});

it('lets only one of two concurrent decisions succeed', function (): void {
    [$programme, $unite] = corrBrouillon();
    $correction = corrJusquA(corrProposer($programme, $unite), StatutCorrection::EnRevue);
    $copiePerimee = CorrectionDonnees::query()->findOrFail($correction->id);

    corrService()->approuver($correction);

    expect(fn () => corrService()->rejeter($copiePerimee, 'Rejet concurrent'))->toThrow(ValidationException::class)
        ->and(CorrectionDonnees::query()->find($correction->id)->statut)->toBe(StatutCorrection::Approuvee);

    corrService()->appliquer($correction);

    expect(fn () => corrService()->appliquer($copiePerimee))->toThrow(ValidationException::class, 'déjà été appliquée');
});

// ---------------------------------------------------------------- Conflits et sûreté

it('turns a correction into a conflict when the value changed before approval, without writing', function (): void {
    [$programme, $unite] = corrBrouillon();
    $correction = corrJusquA(corrProposer($programme, $unite), StatutCorrection::EnRevue);
    app(EditionProgrammeService::class)->modifierUnite($unite, ['coefficient' => '4']);

    $resultat = corrService()->approuver($correction);

    expect($resultat->statut)->toBe(StatutCorrection::Conflit)
        ->and($resultat->motif_conflit)->toContain('4.00')
        ->and($unite->fresh()->coefficient)->toBe('4.00')
        ->and(corrActions($correction))->toBe(['correction.proposee', 'correction.soumise', 'correction.conflit']);
});

it('turns an approved correction into a conflict when the value changed before application', function (): void {
    [$programme, $unite] = corrBrouillon();
    $correction = corrJusquA(corrProposer($programme, $unite), StatutCorrection::Approuvee);
    DB::table('unites_enseignement')->where('id', $unite->id)->update(['coefficient' => 5]);

    $resultat = corrService()->appliquer($correction);

    expect($resultat->statut)->toBe(StatutCorrection::Conflit)
        ->and($resultat->applique_le)->toBeNull()
        ->and($unite->fresh()->coefficient)->toBe('5.00')
        ->and(fn () => corrService()->appliquer($resultat))->toThrow(ValidationException::class);
});

it('keeps the history and reports a conflict when the target was deleted', function (): void {
    [$programme, , $ecue] = corrBrouillon();
    $correction = corrJusquA(corrProposer($programme, $ecue), StatutCorrection::Approuvee);

    app(EditionProgrammeService::class)->retirerMatiere($ecue);
    $correction->refresh();

    expect($correction->programme_matiere_id)->toBeNull()
        ->and($correction->cible_libelle)->toContain('UEF110');

    $resultat = corrService()->appliquer($correction);

    expect($resultat->statut)->toBe(StatutCorrection::Conflit)
        ->and($resultat->motif_conflit)->toContain('supprimé');
});

it('refuses application once the programme left the draft states, leaving the correction approved', function (): void {
    [$programme, $unite] = corrBrouillon();
    $correction = corrJusquA(corrProposer($programme, $unite), StatutCorrection::Approuvee);
    app(ProgrammeService::class)->changerStatut($programme, StatutProgramme::EnRevue);

    expect(fn () => corrService()->appliquer($correction))->toThrow(ValidationException::class, 'n\'accepte pas de correction')
        ->and($correction->fresh()->statut)->toBe(StatutCorrection::Approuvee)
        ->and($unite->fresh()->coefficient)->toBeNull();
});

it('rolls everything back when the editor rejects the value at application time', function (): void {
    [$programme, $unite] = corrBrouillon();
    UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'code' => 'UEF120', 'semestre' => 1]);
    $correction = corrJusquA(corrProposer($programme, $unite, ['champ' => 'code', 'valeur_proposee' => 'UEF120', 'anomalie' => null]), StatutCorrection::Approuvee);
    $journalAvant = JournalAudit::query()->count();

    expect(fn () => corrService()->appliquer($correction))->toThrow(ValidationException::class);

    expect($correction->fresh()->statut)->toBe(StatutCorrection::Approuvee)
        ->and($unite->fresh()->code)->toBe('UEF110')
        ->and(JournalAudit::query()->count())->toBe($journalAvant);
});

it('never reaches grades or registrations: active programmes refuse corrections', function (): void {
    $programme = Programme::factory()->create(['statut' => StatutProgramme::Valide, 'niveau' => Niveau::L1]);
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'semestre' => 1]);
    $ecue = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id]);
    $note = Note::factory()->create(['etudiant_id' => Etudiant::factory()->create()->id, 'matiere_id' => $ecue->matiere_id, 'valeur' => 12]);
    $avant = DB::table('notes')->where('id', $note->id)->first();

    expect(fn () => corrProposer($programme, $ecue, ['anomalie' => null]))->toThrow(ValidationException::class);
    expect(DB::table('notes')->where('id', $note->id)->first())->toEqual($avant)
        ->and($ecue->fresh()->coefficient)->toBe('1.50');
});

// ---------------------------------------------------------------- Base de données et provenance

it('enforces the correction rules in PostgreSQL', function (): void {
    [$programme, $unite, $ecue] = corrBrouillon();
    $ligne = fn (array $surcharge) => fn () => DB::table('corrections_donnees')->insert($surcharge + [
        'programme_id' => $programme->id, 'cible_type' => 'unite', 'unite_enseignement_id' => $unite->id,
        'cible_libelle' => 'UE', 'champ' => 'coefficient', 'motif' => 'm', 'statut' => 'proposee',
    ]);

    expect(sqlState($ligne(['champ' => 'heures_td'])))->toBe('23514')
        ->and(sqlState($ligne(['cible_type' => 'ecue', 'programme_matiere_id' => $ecue->id])))->toBe('23514')
        ->and(sqlState($ligne(['statut' => 'validee'])))->toBe('23514')
        ->and(sqlState($ligne(['motif' => ' '])))->toBe('23514')
        ->and(sqlState($ligne(['statut' => 'rejetee', 'decide_le' => now()])))->toBe('23514')
        ->and(sqlState($ligne(['statut' => 'appliquee', 'decide_le' => now()])))->toBe('23514')
        ->and(sqlState($ligne(['statut' => 'conflit'])))->toBe('23514')
        ->and(sqlState($ligne([])))->toBeNull()
        ->and(sqlState($ligne(['valeur_proposee' => '3'])))->toBe('23505')
        ->and(sqlState($ligne(['statut' => 'annulee'])))->toBeNull();
});

it('stores the imported values at import time and never changes them', function (): void {
    (new ImportProgrammeOfficielService)->importer();
    $ecue = ProgrammeMatiere::query()->whereNotNull('valeurs_importees')->firstOrFail();

    expect(UniteEnseignement::query()->whereNull('valeurs_importees')->count())->toBe(0)
        ->and(ProgrammeMatiere::query()->whereNull('valeurs_importees')->count())->toBe(0)
        ->and($ecue->valeurs_importees)->toEqual(ChampsCorrigeables::instantane($ecue));

    $avant = $ecue->valeurs_importees;
    app(EditionProgrammeService::class)->modifierMatiere($ecue, ['heures_autres' => '7']);

    expect($ecue->fresh()->valeurs_importees)->toBe($avant)
        ->and($ecue->fresh()->heures_autres)->toBe('7.00');
});

it('copies anomalies and imported values as arrays when a programme is duplicated', function (): void {
    [$programme, $unite] = corrBrouillon();
    $programme->update(['statut' => StatutProgramme::Valide, 'specialite_id' => Specialite::factory()->create()->id, 'annee_universitaire_id' => AnneeUniversitaire::factory()->create()->id]);

    $copie = app(ProgrammeService::class)->dupliquer($programme, ['annee_universitaire_id' => AnneeUniversitaire::factory()->create(['actif' => true])->id]);
    $uniteCopiee = $copie->unites()->firstOrFail();

    expect($uniteCopiee->anomalies)->toBe(['COEFFICIENT_UE_ABSENT'])
        ->and($uniteCopiee->valeurs_importees)->toEqual($unite->fresh()->valeurs_importees)
        ->and($uniteCopiee->matieres()->firstOrFail()->anomalies)->toBe(['COEFFICIENT_ECUE_ABSENT']);
});

it('lets a coordinator propose on an assigned programme only', function (): void {
    [$programme, $unite] = corrBrouillon();
    [$autre, $autreUnite] = corrBrouillon();
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    app(RoleService::class)->coordonner($coordinateur, $programme);

    expect($coordinateur->can('create', [CorrectionDonnees::class, $programme]))->toBeTrue()
        ->and($coordinateur->can('create', [CorrectionDonnees::class, $autre]))->toBeFalse();

    $this->actingAs($coordinateur);
    $correction = corrService()->soumettre(corrProposer($programme, $unite));

    expect($correction->propose_par)->toBe($coordinateur->id)
        ->and($coordinateur->can('decider', $correction))->toBeFalse()
        ->and($coordinateur->can('appliquer', $correction))->toBeFalse();
});
