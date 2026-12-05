<?php

use Illuminate\Support\Facades\Route;

// L'application n'a pas de page publique : l'accueil mène au tableau de bord (ou à la connexion).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    // Espace d'administration : au moins une permission d'administration ; chaque page et chaque action
    // vérifient ensuite leur Policy (mêmes règles que l'API).
    Route::middleware('permission')->group(function () {
        Route::livewire('etudiants', 'pages::etudiants.index')->name('etudiants.index');
        Route::livewire('etudiants/{etudiant}', 'pages::etudiants.show')->whereNumber('etudiant')->name('etudiants.show');

        Route::livewire('matieres', 'pages::matieres.index')->name('matieres.index');
        Route::livewire('matieres/{matiere}', 'pages::matieres.show')->whereNumber('matiere')->name('matieres.show');

        Route::livewire('notes', 'pages::notes.index')->name('notes.index');

        Route::livewire('classes', 'pages::classes.index')->name('classes.index');
        Route::livewire('classes/{classe}', 'pages::classes.show')->whereNumber('classe')->name('classes.show');

        Route::livewire('enseignants', 'pages::enseignants.index')->name('enseignants.index');
        Route::livewire('enseignants/{enseignant}', 'pages::enseignants.show')->whereNumber('enseignant')->name('enseignants.show');

        Route::livewire('programmes', 'pages::programmes.index')->name('programmes.index');
        Route::livewire('programmes/{programme}', 'pages::programmes.show')->whereNumber('programme')->name('programmes.show');
        Route::livewire('programmes/{programme}/edition', 'pages::programmes.edition')->whereNumber('programme')->name('programmes.edition');

        // Corrections de données sources (D12) : pages Livewire seulement, aucune API d'écriture.
        Route::livewire('corrections', 'pages::corrections.index')->name('corrections.index');
        Route::livewire('corrections/{correction}', 'pages::corrections.show')->whereNumber('correction')->name('corrections.show');

        Route::livewire('utilisateurs', 'pages::utilisateurs.index')->name('utilisateurs.index');
        Route::livewire('utilisateurs/{utilisateur}', 'pages::utilisateurs.show')->whereNumber('utilisateur')->name('utilisateurs.show');
        Route::livewire('roles', 'pages::roles.index')->name('roles.index');
    });
});

require __DIR__.'/settings.php';
