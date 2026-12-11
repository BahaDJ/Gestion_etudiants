<?php

/*
 * Fixtures du moteur de calcul académique, partagées par les tests (chargées par tests/Pest.php).
 * Valeurs de TEST uniquement : jamais des règles institutionnelles.
 */

use App\Enums\Niveau;
use App\Enums\StatutRegleAcademique;
use App\Enums\TypeNote;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\RegleAcademique;
use App\Models\SaisieNote;
use App\Models\SessionControle;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\FeuilleNotesService;
use App\Services\MoteurResultatsService;
use App\Services\RegleEvaluationService;
use App\Services\ResultatsAcademiquesService;
use App\Services\SessionControleService;
use App\Support\NoeudResultat;
use Illuminate\Support\Str;

/**
 * Valeurs de TEST uniquement (jamais des règles institutionnelles) : chaque test retire ou change ce qu'il vérifie.
 *
 * @return array<string, mixed>
 */
function parametresTest(array $remplacements = []): array
{
    return array_replace([
        'correspondance' => ['DS' => 'CONTROLE_CONTINU', 'TP' => 'CONTROLE_CONTINU', 'EXAMEN' => 'EXAMEN_FINAL'],
        'combinaison' => 'moyenne_des_notes',
        'dispense' => null,
        'ponderation_ue' => 'coefficient',
        'ponderation_semestre' => 'coefficient',
        'ponderation_annee' => 'semestres_egaux',
        'seuil_validation' => '10',
        'compensation' => 'aucune',
        'arrondi_decimales' => 2,
        'arrondi_mode' => 'demi_superieur',
        'mentions' => [['seuil' => '10', 'libelle' => 'M1'], ['seuil' => '12', 'libelle' => 'M2'], ['seuil' => '14', 'libelle' => 'M3']],
        'controle_eligibilite' => 'ecue_des_ue_non_validees',
        'controle_effet' => 'remplace',
        'controle_composante' => 'EXAMEN_FINAL',
        'controle_absence' => 'note_principale_conservee',
        'capitalisation' => 'ue_validee',
        'credits_compensation' => 'acquis',
        'progression' => 'annee_validee',
    ], $remplacements);
}

/**
 * Version de test sans aucun paramètre non décidé (soumissible).
 *
 * @return array<string, mixed>
 */
function parametresComplets(array $remplacements = []): array
{
    return parametresTest(['dispense' => 'exclure_composante', ...$remplacements]);
}

function versionTest(Programme $programme, array $parametres): RegleAcademique
{
    $version = new RegleAcademique(['libelle' => 'Test', 'parametres' => $parametres]);
    $version->annee_universitaire_id = $programme->annee_universitaire_id;
    $version->version = (int) RegleAcademique::query()->where('annee_universitaire_id', $programme->annee_universitaire_id)->max('version') + 1;
    $version->statut = StatutRegleAcademique::Brouillon;
    $version->save();

    return $version;
}

/**
 * Programme L1 :
 *   S1 · UE1 (coef 2, 6 cr) : A (coef 1, 2 cr, CC 30 / EF 70), B (coef 2, 4 cr, EF 100)
 *   S1 · UE2 (coef 1, 4 cr) : C (coef 1, 4 cr, CC 40 / EF 60)
 *   S2 · UE3 (coef 1, 5 cr) : D (coef 1, 5 cr, EF 100)
 *
 * @return array{programme: Programme, etudiant: Etudiant, A: ProgrammeMatiere, B: ProgrammeMatiere, C: ProgrammeMatiere, D: ProgrammeMatiere, UE1: UniteEnseignement, UE2: UniteEnseignement, UE3: UniteEnseignement}
 */
function structureTest(): array
{
    $programme = Programme::factory()->create(['niveau' => Niveau::L1]);
    $ue = fn (string $code, int $semestre, string $coef, int $credits) => UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'code' => $code, 'semestre' => $semestre, 'coefficient' => $coef, 'credits' => $credits]);
    $ecue = function (UniteEnseignement $unite, string $code, string $coef, int $credits, array $poids) {
        $pm = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id, 'code_ecue' => $code, 'coefficient' => $coef, 'credits' => $credits]);
        app(RegleEvaluationService::class)->definir($pm, $poids);

        return $pm->fresh();
    };

    $ue1 = $ue('UE1', 1, '2', 6);
    $ue2 = $ue('UE2', 1, '1', 4);
    $ue3 = $ue('UE3', 2, '1', 5);

    return [
        'programme' => $programme->fresh(),
        'etudiant' => Etudiant::factory()->create(['classe_id' => Classe::factory()->create(['programme_id' => $programme->id])->id]),
        'A' => $ecue($ue1, 'A', '1', 2, ['CONTROLE_CONTINU' => 30, 'EXAMEN_FINAL' => 70]),
        'B' => $ecue($ue1, 'B', '2', 4, ['EXAMEN_FINAL' => 100]),
        'C' => $ecue($ue2, 'C', '1', 4, ['CONTROLE_CONTINU' => 40, 'EXAMEN_FINAL' => 60]),
        'D' => $ecue($ue3, 'D', '1', 5, ['EXAMEN_FINAL' => 100]),
        'UE1' => $ue1, 'UE2' => $ue2, 'UE3' => $ue3,
    ];
}

function saisiePubliee(ProgrammeMatiere $pm, Etudiant $etudiant, string $type, string $statut, ?string $valeur, string $statutFeuille = 'publiee'): SaisieNote
{
    $feuille = FeuilleNotes::query()->forceCreate(['programme_matiere_id' => $pm->id, 'type' => $type, 'libelle' => $type.' '.Str::random(6), 'statut' => $statutFeuille, 'publiee_le' => now()]);

    return SaisieNote::query()->forceCreate(['feuille_notes_id' => $feuille->id, 'etudiant_id' => $etudiant->id, 'statut' => $statut, 'valeur' => $valeur]);
}

/**
 * A : DS 12, TP 14 (CC = 13), EXAMEN 10 → 13 × 30 % + 10 × 70 % = 10,9
 * B : EXAMEN 15 → 15 ; C : DS 8, EXAMEN 11 → 9,8 ; D : EXAMEN 16 → 16
 */
function notesCompletes(array $s): void
{
    $e = $s['etudiant'];
    saisiePubliee($s['A'], $e, 'DS', 'note', '12');
    saisiePubliee($s['A'], $e, 'TP', 'note', '14');
    saisiePubliee($s['A'], $e, 'EXAMEN', 'note', '10');
    saisiePubliee($s['B'], $e, 'EXAMEN', 'note', '15');
    saisiePubliee($s['C'], $e, 'DS', 'note', '8');
    saisiePubliee($s['C'], $e, 'EXAMEN', 'note', '11');
    saisiePubliee($s['D'], $e, 'EXAMEN', 'note', '16');
}

function moteur(array $s, string $periode, array $parametres): NoeudResultat
{
    return app(MoteurResultatsService::class)->calculer($s['etudiant'], $s['programme'], $periode, versionTest($s['programme'], $parametres));
}

function noeud(NoeudResultat $racine, string $code): NoeudResultat
{
    foreach ($racine->enfants as $enfant) {
        if ($enfant->code === $code) {
            return $enfant;
        }
        $trouve = rescue(fn () => noeud($enfant, $code), null, false);
        if ($trouve !== null) {
            return $trouve;
        }
    }

    throw new RuntimeException("Nœud {$code} introuvable");
}

function versionApprouvee(Programme $programme, array $parametres): RegleAcademique
{
    $version = versionTest($programme, $parametres);
    $version->forceFill(['statut' => StatutRegleAcademique::Approuvee, 'approuvee_le' => now()])->save();

    return $version;
}

/**
 * Structure de test (voir HelpersAcademiques) : C = 9,8 → UE2 non validée, S1 non validé (compensation « aucune »).
 * Valeurs de règles : fixtures de test, jamais des règles institutionnelles.
 *
 * @return array<string, mixed>
 */
function cycleControle(array $parametres = []): array
{
    $s = structureTest();
    notesCompletes($s);
    versionApprouvee($s['programme'], parametresComplets($parametres));
    $s['admin'] = User::factory()->admin()->create();
    test()->actingAs($s['admin']);
    app(ResultatsAcademiquesService::class)->figer($s['programme'], 'S1');
    $s['session'] = app(SessionControleService::class)->creer($s['programme'], 1, 'Contrôle S1', today()->subDay()->toDateString(), today()->addWeek()->toDateString());

    return $s;
}

/**
 * Feuille de contrôle complète : création, saisie, soumission, revue, approbation (autre compte), publication.
 *
 * @param  array<int, array{statut: string, valeur?: string}>  $lignes
 */
function publierControle(SessionControle $session, ProgrammeMatiere $pm, array $lignes): void
{
    $feuilles = app(FeuilleNotesService::class);
    test()->actingAs(User::factory()->admin()->create());
    $feuille = $feuilles->creer($pm->fresh(), TypeNote::EXAMEN, 'Contrôle '.$pm->code_ecue, $session->fresh());
    $feuilles->enregistrerSaisies($feuille, $lignes);
    $feuilles->soumettre($feuille);
    test()->actingAs(User::factory()->admin()->create());
    $feuilles->prendreEnRevue($feuille->fresh());
    $feuilles->approuver($feuille->fresh());
    $feuilles->publier($feuille->fresh());
}
