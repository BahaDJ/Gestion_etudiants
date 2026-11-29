<?php

use App\Enums\StatutEvaluation;
use App\Enums\StatutProgramme;
use App\Models\AnneeUniversitaire;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\RegleEvaluation;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use App\Services\Import\ImportProgrammeOfficielService;
use App\Services\MoyenneEcueService;

function importerAcad(bool $simulation = false): array
{
    return (new ImportProgrammeOfficielService)->importer($simulation)->toArray();
}

function configurationImporteeAcad(string $codeUe, int $ordre): ProgrammeMatiere
{
    return ProgrammeMatiere::query()
        ->whereHas('unite', fn ($requete) => $requete->where('code', $codeUe))
        ->where('ordre', $ordre)
        ->firstOrFail();
}

/**
 * @param  callable(array<string, mixed>): array<string, mixed>  $modification
 */
function fichierImportModifieAcad(callable $modification): string
{
    $donnees = json_decode((string) file_get_contents(database_path('data/academic/glsi_fiches_matieres.json')), true);
    $chemin = tempnam(sys_get_temp_dir(), 'import-acad-').'.json';
    file_put_contents($chemin, json_encode($modification($donnees)));

    return $chemin;
}

it('imports the three documents as draft programs: 28 UE and 57 ECUE', function (): void {
    $this->artisan('academic:import')->assertSuccessful();

    expect(Programme::query()->count())->toBe(3)
        ->and(Programme::query()->where('statut', StatutProgramme::Brouillon->value)->count())->toBe(3)
        ->and(UniteEnseignement::query()->count())->toBe(28)
        ->and(ProgrammeMatiere::query()->count())->toBe(57)
        ->and(Matiere::query()->whereNotNull('import_key')->count())->toBe(57);
});

it('never creates a specialty, an academic year, a class or a grade', function (): void {
    importerAcad();

    expect(Specialite::query()->count())->toBe(0)
        ->and(AnneeUniversitaire::query()->count())->toBe(0)
        ->and(Programme::query()->whereNotNull('specialite_id')->orWhereNotNull('annee_universitaire_id')->count())->toBe(0)
        ->and(UniteEnseignement::query()->where('semestre', 6)->count())->toBe(0);
});

it('never presents imported programs as official: draft programs cannot receive classes', function (): void {
    importerAcad();

    foreach (Programme::query()->get() as $programme) {
        expect($programme->estValide())->toBeFalse()->and($programme->source_document)->toBeString();
    }
});

it('is idempotent: a second run creates nothing and modifies nothing', function (): void {
    $premier = importerAcad();
    $avant = [Programme::query()->count(), UniteEnseignement::query()->count(), ProgrammeMatiere::query()->count(), Matiere::query()->count(), RegleEvaluation::query()->count()];
    $horodatage = ProgrammeMatiere::query()->max('updated_at');

    $second = importerAcad();

    expect([Programme::query()->count(), UniteEnseignement::query()->count(), ProgrammeMatiere::query()->count(), Matiere::query()->count(), RegleEvaluation::query()->count()])->toBe($avant)
        ->and(ProgrammeMatiere::query()->max('updated_at'))->toBe($horodatage)
        ->and($premier['compteurs']['configurations_creees'])->toBe(57)
        ->and($second['compteurs']['configurations_creees'])->toBe(0)
        ->and($second['compteurs']['configurations_existantes'])->toBe(57)
        ->and($second['compteurs']['programmes_crees'])->toBe(0)
        ->and($second['compteurs']['matieres_creees'])->toBe(0)
        ->and($second['divergences_avec_la_base'])->toBe([]);
});

it('preserves the contradictory UE coefficients as unconfirmed', function (): void {
    importerAcad();

    foreach (['UEF330' => '3.00', 'UEF530' => '1.00'] as $code => $coefficient) {
        $unite = UniteEnseignement::query()->where('code', $code)->firstOrFail();

        expect($unite->coefficient)->toBe($coefficient)
            ->and($unite->statut_donnees->value)->toBe('a_confirmer')
            ->and($unite->anomalies)->toContain('COEFFICIENT_UE_CONTRADICTOIRE');
    }
});

it('preserves missing coefficients as null', function (): void {
    importerAcad();

    foreach (['UEF310', 'UEO140', 'UEO410', 'UEO510'] as $code) {
        expect(UniteEnseignement::query()->where('code', $code)->firstOrFail()->coefficient)->toBeNull();
    }

    expect(configurationImporteeAcad('UEF310', 1)->coefficient)->toBeNull()
        ->and(configurationImporteeAcad('UEO140', 1)->coefficient)->toBeNull();
});

it('preserves unreadable TD/TP hours as null with an anomaly and never as zero', function (): void {
    importerAcad();

    foreach ([1, 2] as $ordre) {
        $configuration = configurationImporteeAcad('UEF410', $ordre);

        expect($configuration->heures_td)->toBeNull()
            ->and($configuration->heures_tp)->toBeNull()
            ->and($configuration->anomalies)->toContain('HEURES_TD_TP_ILLISIBLES');
    }

    expect(configurationImporteeAcad('UEF410', 1)->heures_cours)->toBe('21.00')
        ->and(configurationImporteeAcad('UEF410', 2)->heures_cours)->toBe('10.50')
        ->and(ProgrammeMatiere::query()->where('heures_cours', 0)->orWhere('heures_td', 0)->orWhere('heures_tp', 0)->count())->toBe(0);
});

it('preserves duplicate ECUE codes and original codes even when they look inconsistent', function (): void {
    importerAcad();

    expect(ProgrammeMatiere::query()->where('code_ecue_annexe', 'ECUEF511')->count())->toBe(3)
        ->and(ProgrammeMatiere::query()->where('code_ecue_annexe', 'ECUEF411')->count())->toBe(3)
        ->and(configurationImporteeAcad('UEF410', 2)->code_ecue)->toBe('ECUEF4112')
        ->and(configurationImporteeAcad('UEF410', 2)->code_ecue_annexe)->toBe('ECUEF412')
        ->and(configurationImporteeAcad('UET510', 1)->code_ecue)->toBe('ECUET511')
        ->and(configurationImporteeAcad('UET510', 1)->code_ecue_annexe)->toBe('ECUEF511')
        ->and(configurationImporteeAcad('UEF330', 1)->code_ecue)->toBeNull()
        ->and(configurationImporteeAcad('UEF410', 1)->anomalies)->toContain('CODE_ECUE_DUPLIQUE');
});

it('keeps section and annex titles side by side without resolving the differences', function (): void {
    importerAcad();

    $configuration = configurationImporteeAcad('UEF510', 2);

    expect($configuration->matiere->intitule)->toBe('Virtualisation et Cloud')
        ->and($configuration->intitule_annexe)->toBe('Cloud et Virtualisation')
        ->and($configuration->anomalies)->toContain('INTITULE_ANNEXE_DIFFERENT')
        ->and(configurationImporteeAcad('UEF320', 2)->anomalies)->toContain('ANNEXE_TITRE_RECOPIE_D_UNE_AUTRE_ECUE')
        ->and(configurationImporteeAcad('UEF320', 2)->code_ecue_annexe)->toBeNull();
});

it('imports assessment weights only where the documents state them clearly', function (): void {
    importerAcad();

    $verifiee = configurationImporteeAcad('UEF110', 1);
    expect($verifiee->evaluation_statut)->toBe(StatutEvaluation::Verifie)
        ->and($verifiee->regles()->count())->toBe(2)
        ->and((float) $verifiee->regles()->sum('poids'))->toBe(100.0);

    // Pondérations ambiguës (40/40/20 mal placées), absentes, ou en contradiction avec le régime : aucune règle calculable.
    expect(configurationImporteeAcad('UET110', 1)->evaluation_statut)->toBe(StatutEvaluation::Incomplet)
        ->and(configurationImporteeAcad('UET110', 1)->regles()->count())->toBe(0)
        ->and(configurationImporteeAcad('UET210', 1)->evaluation_statut)->toBe(StatutEvaluation::Absent)
        ->and(configurationImporteeAcad('UEO410', 1)->evaluation_statut)->toBe(StatutEvaluation::Absent)
        ->and(configurationImporteeAcad('UET410', 1)->evaluation_statut)->toBe(StatutEvaluation::NonConfirme)
        ->and(configurationImporteeAcad('UET410', 1)->regles()->count())->toBe(2);
});

it('makes the ECUE average available only for verified and complete rules', function (): void {
    importerAcad();
    $service = app(MoyenneEcueService::class);

    $verifiee = $service->calculer(configurationImporteeAcad('UEF110', 1), ['CONTROLE_CONTINU' => 10, 'EXAMEN_FINAL' => 14]);
    $nonConfirmee = $service->calculer(configurationImporteeAcad('UET410', 1), ['CONTROLE_CONTINU' => 10, 'EXAMEN_FINAL' => 14]);
    $ambigue = $service->calculer(configurationImporteeAcad('UET110', 1), ['CONTROLE_CONTINU' => 10, 'EXAMEN_FINAL' => 14]);

    expect($verifiee->moyenne)->toBe('12.800000')
        ->and($nonConfirmee->disponible)->toBeFalse()
        ->and($ambigue->disponible)->toBeFalse();
});

it('keeps source references and review status on every imported record', function (): void {
    importerAcad();

    expect(UniteEnseignement::query()->whereNull('source_document')->orWhereNull('source_section')->count())->toBe(0)
        ->and(ProgrammeMatiere::query()->whereNull('source_document')->orWhereNull('source_section')->count())->toBe(0)
        ->and(UniteEnseignement::query()->where('code', 'UEF110')->firstOrFail()->statut_donnees->value)->toBe('verifie')
        ->and(UniteEnseignement::query()->where('code', 'UEF530')->firstOrFail()->source_document)->toBe('Fiche_matière_GLSI_S5_S6.md');
});

it('flags optional units and does not infer any selection rule', function (): void {
    importerAcad();

    $unite = UniteEnseignement::query()->where('code', 'UEO510')->firstOrFail();

    expect($unite->optionnelle)->toBeTrue()
        ->and($unite->anomalies)->toContain('UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE')
        ->and($unite->credits)->toBe(6)
        ->and($unite->matieres()->count())->toBe(3);
});

it('does not overwrite manually modified data and reports the divergence instead', function (): void {
    importerAcad();
    $configuration = configurationImporteeAcad('UEF110', 1);
    $configuration->update(['coefficient' => 9]);

    $rapport = importerAcad();

    expect($configuration->fresh()->coefficient)->toBe('9.00')
        ->and(collect($rapport['divergences_avec_la_base'])->pluck('champs', 'reference')->flatten()->all())->toContain('coefficient');
});

it('leaves a validated program untouched', function (): void {
    importerAcad();
    $programme = Programme::query()->where('niveau', 'L1')->firstOrFail();
    $programme->update([
        'specialite_id' => Specialite::factory()->create()->id,
        'annee_universitaire_id' => AnneeUniversitaire::factory()->create()->id,
        'statut' => StatutProgramme::Valide,
    ]);
    UniteEnseignement::query()->where('programme_id', $programme->id)->where('code', 'UEF110')->firstOrFail()->update(['intitule' => 'Corrigé à la main']);

    $rapport = importerAcad();

    expect(UniteEnseignement::query()->where('code', 'UEF110')->firstOrFail()->intitule)->toBe('Corrigé à la main')
        ->and(collect($rapport['exclues'])->pluck('raison')->implode(' '))->toContain('déjà validé');
});

it('never merges with an existing subject that merely has the same title', function (): void {
    $homonyme = Matiere::factory()->create(['intitule' => 'Algèbre I', 'coefficient' => 2]);

    $rapport = importerAcad();

    expect(ProgrammeMatiere::query()->count())->toBe(56)
        ->and(ProgrammeMatiere::query()->where('matiere_id', $homonyme->id)->count())->toBe(0)
        ->and($homonyme->fresh()->import_key)->toBeNull()
        ->and($rapport['exclues'])->toHaveCount(1)
        ->and($rapport['exclues'][0]['reference'])->toContain('UEF110');
});

it('leaves existing legacy subjects, teachers and grades untouched', function (): void {
    $legacy = Matiere::factory()->create(['intitule' => 'Architectures orientées services', 'coefficient' => 3]);

    importerAcad();

    expect($legacy->fresh()->coefficient)->toBe('3.00')->and($legacy->fresh()->enseignant_id)->not->toBeNull();
});

it('writes nothing in dry-run mode', function (): void {
    $rapport = importerAcad(simulation: true);

    expect($rapport['simulation'])->toBeTrue()
        ->and($rapport['compteurs']['configurations_creees'])->toBe(57)
        ->and(Programme::query()->count())->toBe(0)
        ->and(Matiere::query()->count())->toBe(0)
        ->and(UniteEnseignement::query()->count())->toBe(0);
});

it('produces a structured review report with every required section', function (): void {
    $rapport = importerAcad();

    expect($rapport)->toHaveKeys(['valeurs_verifiees', 'importees_a_confirmer', 'exclues', 'codes_dupliques', 'contradictions', 'informations_manquantes', 'valeurs_illisibles', 'ambiguites'])
        ->and($rapport['valeurs_verifiees']['ecue'])->toBeGreaterThan(0)
        ->and($rapport['codes_dupliques'])->not->toBeEmpty()
        ->and(collect($rapport['contradictions'])->pluck('anomalie')->all())->toContain('COEFFICIENT_UE_CONTRADICTOIRE')
        ->and(collect($rapport['informations_manquantes'])->pluck('anomalie')->all())->toContain('COEFFICIENT_UE_ABSENT');

    $markdown = (new ImportProgrammeOfficielService)->importer(true)->toMarkdown();
    expect($markdown)->toContain('## 1. Valeurs vérifiées')->toContain('## 5. Contradictions')->toContain('COEFFICIENT_UE_CONTRADICTOIRE');
});

it('writes the Markdown review report when asked', function (): void {
    $chemin = tempnam(sys_get_temp_dir(), 'rapport-acad-').'.md';

    $this->artisan('academic:import', ['--dry-run' => true, '--report' => $chemin])->assertSuccessful();

    expect(file_get_contents($chemin))->toContain('Rapport de revue');
    unlink($chemin);
});

it('refuses a corrupted data file and keeps the database unchanged', function (): void {
    $verifieIncomplet = fichierImportModifieAcad(function (array $donnees): array {
        $donnees['programmes'][0]['unites'][0]['ecues'][0]['evaluation'] = [['composante' => 'CONTROLE_CONTINU', 'poids' => '30.00']];

        return $donnees;
    });
    $anomalieInconnue = fichierImportModifieAcad(function (array $donnees): array {
        $donnees['programmes'][2]['unites'][0]['anomalies'] = ['CODE_INVENTE'];

        return $donnees;
    });
    $semestreIncompatible = fichierImportModifieAcad(function (array $donnees): array {
        $donnees['programmes'][0]['unites'][0]['semestre'] = 3;

        return $donnees;
    });

    foreach ([$verifieIncomplet, $anomalieInconnue, $semestreIncompatible] as $chemin) {
        expect(fn () => (new ImportProgrammeOfficielService($chemin))->importer())->toThrow(RuntimeException::class);
        expect(Programme::query()->count())->toBe(0)->and(Matiere::query()->count())->toBe(0);
        unlink($chemin);
    }
});

it('fails cleanly when the data file is missing or invalid', function (): void {
    $this->artisan('academic:import', ['--file' => '/chemin/inexistant.json'])->assertFailed();

    $vide = tempnam(sys_get_temp_dir(), 'import-vide-');
    file_put_contents($vide, '{"version": 2}');
    $this->artisan('academic:import', ['--file' => $vide])->assertFailed();
    unlink($vide);

    expect(Programme::query()->count())->toBe(0);
});
