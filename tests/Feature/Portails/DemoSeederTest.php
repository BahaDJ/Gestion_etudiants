<?php

use App\Enums\StatutFeuille;
use App\Models\FeuilleNotes;
use App\Models\User;
use Database\Seeders\DemoPortailsSeeder;

test('le jeu de démonstration suit le vrai cycle des feuilles et ne fabrique aucune décision', function () {
    $this->seed(DemoPortailsSeeder::class);

    expect(User::query()->where('email', 'like', '%.demo@exemple.test')->count())->toBe(4)
        ->and(FeuilleNotes::query()->where('statut', StatutFeuille::Publiee->value)->count())->toBe(2)
        ->and(FeuilleNotes::query()->where('statut', StatutFeuille::Brouillon->value)->whereNotNull('motif_renvoi')->count())->toBe(1)
        ->and(DB::table('resultats_academiques')->count())->toBe(0)
        ->and(DB::table('regles_academiques')->count())->toBe(0)
        ->and(DB::table('sessions_controle')->count())->toBe(0)
        ->and(DB::table('decisions_progression')->count())->toBe(0);
});

test('le jeu de démonstration refuse une seconde exécution sans rien modifier', function () {
    $this->seed(DemoPortailsSeeder::class);
    $avant = FeuilleNotes::query()->count();

    expect(fn () => $this->seed(DemoPortailsSeeder::class))->toThrow(RuntimeException::class, 'déjà présent');
    expect(FeuilleNotes::query()->count())->toBe($avant);
});

test('le jeu de démonstration est refusé en production', function () {
    app()->detectEnvironment(fn () => 'production');

    // Appel direct : db:seed demanderait une confirmation interactive en production.
    expect(fn () => app(DemoPortailsSeeder::class)->run())->toThrow(RuntimeException::class, 'production');
    expect(User::query()->count())->toBe(0);
});
