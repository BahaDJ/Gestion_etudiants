<?php

use App\Http\Controllers\Api\AffectationEnseignantController;
use App\Http\Controllers\Api\EtudiantController;
use App\Http\Controllers\Api\MatiereController;
use App\Http\Controllers\Api\ProgrammeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Services HTTP (JSON), préfixe /api
|--------------------------------------------------------------------------
|
| L'authentification est celle de l'application (session, garde « web ») : le groupe
| « web » fournit donc session et CSRF. Les routes d'administration exigent le rôle admin
| (garde grossière) ; chaque action est en plus contrôlée par sa Policy.
|
*/

Route::pattern('etudiant', '[0-9]+');
Route::pattern('matiere', '[0-9]+');
Route::pattern('programme', '[0-9]+');
Route::pattern('programmeMatiere', '[0-9]+');
Route::pattern('affectation', '[0-9]+');

Route::name('api.')
    ->middleware(['web', 'auth', 'role:admin'])
    ->group(function (): void {
        Route::apiResource('etudiants', EtudiantController::class);
        Route::apiResource('matieres', MatiereController::class)->parameters(['matieres' => 'matiere']);

        // Programmes (lecture seule) et affectations d'enseignants : administrateurs uniquement.
        Route::get('programmes', [ProgrammeController::class, 'index'])->name('programmes.index');
        Route::get('programmes/{programme}', [ProgrammeController::class, 'show'])->name('programmes.show');
        Route::get('programme-matieres/{programmeMatiere}/affectations', [AffectationEnseignantController::class, 'index'])->name('affectations.index');
        Route::post('programme-matieres/{programmeMatiere}/affectations', [AffectationEnseignantController::class, 'store'])->name('affectations.store');
        Route::post('affectations/{affectation}/remplacement', [AffectationEnseignantController::class, 'remplacer'])->name('affectations.remplacer');
    });
