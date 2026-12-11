<?php

use App\Http\Controllers\ActivationCompteController;
use Illuminate\Support\Facades\Route;

// Seule page publique : présentation statique de la plateforme, sans aucune donnée de l'application.
Route::view('/', 'welcome')->name('home');

// Activation d'un compte par invitation (premier accès) : invités uniquement, limitée par IP.
Route::middleware(['guest', 'throttle:activation'])->group(function (): void {
    Route::get('activation/{jeton}', [ActivationCompteController::class, 'show'])->name('activation.show');
    Route::post('activation/{jeton}', [ActivationCompteController::class, 'store'])->name('activation.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    // Espace enseignant (D09) : ses propres affectations, hors espace d'administration.
    Route::livewire('mes-affectations', 'pages::mes-affectations')
        ->middleware('permission:affectations.voir_siennes')->name('mes-affectations');
    Route::livewire('mes-etudiants', 'pages::mes-etudiants')
        ->middleware('permission:notes.saisir_siennes')->name('mes-etudiants');

    // Espace étudiant : son propre dossier (fiche liée au compte), hors espace d'administration.
    Route::livewire('mon-dossier', 'pages::mon-dossier')
        ->middleware('permission:dossier.voir_sien')->name('mon-dossier');
    Route::livewire('mes-notes', 'pages::mes-notes')
        ->middleware('permission:dossier.voir_sien')->name('mes-notes');
    Route::livewire('mon-parcours', 'pages::mon-parcours')
        ->middleware('permission:dossier.voir_sien')->name('mon-parcours');

    // Feuilles de notes : enseignants (leurs matières), coordinateurs (leurs programmes), notes.voir (toutes).
    // Chaque page et chaque action revérifient FeuilleNotesPolicy (périmètre et état).
    Route::middleware('permission:notes.voir,notes.saisir_siennes,programmes.coordonner')->group(function (): void {
        Route::livewire('feuilles', 'pages::feuilles.index')->name('feuilles.index');
        Route::livewire('feuilles/{feuille}', 'pages::feuilles.show')->whereNumber('feuille')->name('feuilles.show');
    });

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
        Route::livewire('programmes/{programme}/resultats', 'pages::programmes.resultats')->whereNumber('programme')->name('programmes.resultats');
        Route::livewire('programmes/{programme}/controle', 'pages::programmes.controle')->whereNumber('programme')->name('programmes.controle');
        Route::livewire('programmes/{programme}/options', 'pages::programmes.options')->whereNumber('programme')->name('programmes.options');
        Route::livewire('programmes/{programme}/progression', 'pages::programmes.progression')->whereNumber('programme')->name('programmes.progression');

        // Moteur de calcul académique : versions de règles (RegleAcademiquePolicy).
        Route::livewire('regles-academiques', 'pages::regles-academiques')->name('regles-academiques.index');

        // Corrections de données sources (D12) : pages Livewire seulement, aucune API d'écriture.
        Route::livewire('corrections', 'pages::corrections.index')->name('corrections.index');
        Route::livewire('corrections/{correction}', 'pages::corrections.show')->whereNumber('correction')->name('corrections.show');

        Route::livewire('utilisateurs', 'pages::utilisateurs.index')->name('utilisateurs.index');
        Route::livewire('utilisateurs/regularisation', 'pages::utilisateurs.regularisation')->name('utilisateurs.regularisation');
        Route::livewire('utilisateurs/{utilisateur}', 'pages::utilisateurs.show')->whereNumber('utilisateur')->name('utilisateurs.show');
        Route::livewire('roles', 'pages::roles.index')->name('roles.index');
    });
});

require __DIR__.'/settings.php';
