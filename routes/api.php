<?php

use App\Http\Controllers\Api\AffectationEnseignantController;
use App\Http\Controllers\Api\ClasseController;
use App\Http\Controllers\Api\EnseignantController;
use App\Http\Controllers\Api\EtudiantController;
use App\Http\Controllers\Api\InscriptionController;
use App\Http\Controllers\Api\MatiereController;
use App\Http\Controllers\Api\MesAffectationsController;
use App\Http\Controllers\Api\NoteController;
use App\Http\Controllers\Api\ProgrammeController;
use App\Http\Controllers\Api\ResultatEtudiantController;
use App\Http\Controllers\Api\StatistiquesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Services HTTP (JSON), préfixe /api
|--------------------------------------------------------------------------
|
| L'authentification est celle de l'application (session, garde « web ») : le groupe
| « web » fournit donc session et CSRF. Les routes d'administration exigent au moins une permission
| d'administration (garde grossière) ; chaque action est en plus contrôlée par sa Policy (droit et périmètre).
|
*/

Route::pattern('etudiant', '[0-9]+');
Route::pattern('matiere', '[0-9]+');
Route::pattern('note', '[0-9]+');
Route::pattern('programme', '[0-9]+');
Route::pattern('programmeMatiere', '[0-9]+');
Route::pattern('affectation', '[0-9]+');
Route::pattern('inscription', '[0-9]+');
Route::pattern('enseignant', '[0-9]+');
Route::pattern('classe', '[0-9]+');

Route::name('api.')
    ->middleware(['web', 'auth', 'permission'])
    ->group(function (): void {
        Route::apiResource('etudiants', EtudiantController::class);
        Route::apiResource('matieres', MatiereController::class)->parameters(['matieres' => 'matiere']);
        Route::apiResource('notes', NoteController::class);

        // Notes et résultats d'un étudiant (calcul unique : ResultatEtudiantService).
        Route::get('etudiants/{etudiant}/notes', [NoteController::class, 'parEtudiant'])->name('etudiants.notes');
        Route::get('etudiants/{etudiant}/moyenne', ResultatEtudiantController::class)->name('etudiants.moyenne');

        // Listes de référence en lecture seule (formulaires et filtres) et compteurs du tableau de bord.
        Route::get('classes', [ClasseController::class, 'index'])->name('classes.index');
        Route::post('classes', [ClasseController::class, 'store'])->name('classes.store');
        Route::get('classes/{classe}', [ClasseController::class, 'show'])->name('classes.show');
        Route::match(['put', 'patch'], 'classes/{classe}', [ClasseController::class, 'update'])->name('classes.update');
        Route::post('classes/{classe}/statut', [ClasseController::class, 'changerStatut'])->name('classes.statut');
        Route::get('enseignants', [EnseignantController::class, 'index'])->name('enseignants.index');
        Route::post('enseignants', [EnseignantController::class, 'store'])->name('enseignants.store');
        Route::get('enseignants/{enseignant}', [EnseignantController::class, 'show'])->name('enseignants.show');
        Route::match(['put', 'patch'], 'enseignants/{enseignant}', [EnseignantController::class, 'update'])->name('enseignants.update');
        Route::post('enseignants/{enseignant}/statut', [EnseignantController::class, 'changerStatut'])->name('enseignants.statut');
        Route::get('statistiques', StatistiquesController::class)->name('statistiques');

        // Programmes (lecture seule) et affectations d'enseignants : administrateurs uniquement.
        Route::get('programmes', [ProgrammeController::class, 'index'])->name('programmes.index');
        Route::get('programmes/{programme}', [ProgrammeController::class, 'show'])->name('programmes.show');
        Route::get('programme-matieres/{programmeMatiere}/affectations', [AffectationEnseignantController::class, 'index'])->name('affectations.index');
        Route::post('programme-matieres/{programmeMatiere}/affectations', [AffectationEnseignantController::class, 'store'])->name('affectations.store');
        Route::post('affectations/{affectation}/remplacement', [AffectationEnseignantController::class, 'remplacer'])->name('affectations.remplacer');

        // Cycle de vie (D17), duplication vers une année (D01) et journal d'un programme.
        Route::post('programmes/{programme}/statut', [ProgrammeController::class, 'changerStatut'])->name('programmes.statut');
        Route::post('programmes/{programme}/duplication', [ProgrammeController::class, 'dupliquer'])->name('programmes.dupliquer');
        Route::get('programmes/{programme}/journal', [ProgrammeController::class, 'journal'])->name('programmes.journal');

        // Historique d'inscription (D08).
        Route::get('etudiants/{etudiant}/inscriptions', [InscriptionController::class, 'index'])->name('etudiants.inscriptions.index');
        Route::post('etudiants/{etudiant}/inscriptions', [InscriptionController::class, 'store'])->name('etudiants.inscriptions.store');
        Route::post('inscriptions/{inscription}/cloture', [InscriptionController::class, 'cloturer'])->name('inscriptions.cloturer');

        // Liaison d'une fiche enseignant à un compte (D09).
        Route::put('enseignants/{enseignant}/compte', [EnseignantController::class, 'lierCompte'])->name('enseignants.compte.lier');
        Route::delete('enseignants/{enseignant}/compte', [EnseignantController::class, 'delierCompte'])->name('enseignants.compte.delier');
    });

// Espace enseignant (D09) : uniquement ses propres affectations, l'enseignant étant déduit du compte connecté.
Route::name('api.')
    ->middleware(['web', 'auth', 'permission:affectations.voir_siennes'])
    ->group(function (): void {
        Route::get('mes-affectations', MesAffectationsController::class)->name('mes-affectations');
    });
