<?php

use Illuminate\Support\Facades\Route;

// L'application n'a pas de page publique : l'accueil mène au tableau de bord (ou à la connexion).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    // Gestion académique : réservée aux administrateurs (mêmes règles que l'API, via les Policies).
    Route::middleware('role:admin')->group(function () {
        Route::livewire('etudiants', 'pages::etudiants.index')->name('etudiants.index');
        Route::livewire('etudiants/{etudiant}', 'pages::etudiants.show')->whereNumber('etudiant')->name('etudiants.show');

        Route::livewire('matieres', 'pages::matieres.index')->name('matieres.index');
        Route::livewire('matieres/{matiere}', 'pages::matieres.show')->whereNumber('matiere')->name('matieres.show');

        Route::livewire('notes', 'pages::notes.index')->name('notes.index');

        Route::livewire('programmes', 'pages::programmes.index')->name('programmes.index');
        Route::livewire('programmes/{programme}', 'pages::programmes.show')->whereNumber('programme')->name('programmes.show');
    });
});

require __DIR__.'/settings.php';
