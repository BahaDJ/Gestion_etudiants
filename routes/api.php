<?php

use App\Http\Controllers\Api\EtudiantController;
use App\Http\Controllers\Api\MatiereController;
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

Route::name('api.')
    ->middleware(['web', 'auth', 'role:admin'])
    ->group(function (): void {
        Route::apiResource('etudiants', EtudiantController::class);
        Route::apiResource('matieres', MatiereController::class)->parameters(['matieres' => 'matiere']);
    });
