<?php

use App\Enums\StatutFeuille;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\Inscription;
use App\Models\Note;
use App\Models\User;
use App\Services\ResultatEtudiantService;

it('populates a coherent demo establishment, idempotently, without touching existing data', function (): void {
    $existant = Etudiant::factory()->create(['email' => 'reel@exemple.tn']);
    $avant = $existant->fresh()?->toArray();

    $this->artisan('demo:populate', ['--password' => 'Demo-Test-2026'])->assertSuccessful();

    $comptes = fn () => [User::query()->count(), Etudiant::query()->count(), Note::query()->count(), FeuilleNotes::query()->count()];
    $apresPremier = $comptes();

    expect(Etudiant::query()->where('email', 'like', '%@etud.fst-demo.test')->count())->toBe(84)
        ->and(Inscription::query()->where('statut', 'active')->count())->toBe(84)
        ->and(FeuilleNotes::query()->where('statut', StatutFeuille::Publiee->value)->count())->toBeGreaterThan(50)
        ->and(FeuilleNotes::query()->whereIn('statut', ['brouillon', 'soumise', 'en_revue'])->count())->toBe(4)
        ->and(Note::query()->whereNull('feuille_notes_id')->whereHas('etudiant', fn ($q) => $q->where('email', 'like', '%fst-demo.test'))->exists())->toBeFalse()
        ->and(Note::query()->where(fn ($q) => $q->where('valeur', '<', 0)->orWhere('valeur', '>', 20))->exists())->toBeFalse()
        ->and($existant->fresh()?->toArray())->toBe($avant);

    // Les comptes de démonstration se connectent avec le mot de passe commun.
    $this->post(route('login.store'), ['email' => 'admin.academique@fst-demo.test', 'password' => 'Demo-Test-2026'])->assertRedirect();
    $this->assertAuthenticated();

    // Résultats indicatifs calculés par le service officiel : moyennes variées, pas toutes identiques.
    $moyennes = Etudiant::query()->where('email', 'like', '%@etud.fst-demo.test')->get()
        ->map(fn (Etudiant $e) => app(ResultatEtudiantService::class)->pour($e)['moyenne_generale']);
    expect($moyennes->filter()->count())->toBe(84)
        ->and($moyennes->unique()->count())->toBeGreaterThan(40)
        ->and($moyennes->min())->toBeLessThan(10)
        ->and($moyennes->max())->toBeGreaterThan(14);

    $this->artisan('demo:populate', ['--password' => 'Demo-Test-2026'])->assertSuccessful();
    expect($comptes())->toBe($apresPremier);

    // Chaque espace s'affiche avec ces données, pour chaque rôle.
    $compte = fn (string $email) => User::query()->where('email', $email)->firstOrFail();
    $etudiant = Etudiant::query()->where('email', 'like', '%@etud.fst-demo.test')->firstOrFail();
    $programme = $etudiant->classe->programme_id;
    $pagesAdmin = ['dashboard', 'etudiants', "etudiants/{$etudiant->id}", 'enseignants', 'classes', "classes/{$etudiant->classe_id}", 'matieres', 'notes',
        'programmes', "programmes/{$programme}", "programmes/{$programme}/resultats", "programmes/{$programme}/options", 'feuilles', 'utilisateurs', 'roles'];

    foreach ($pagesAdmin as $page) {
        $this->actingAs($compte('admin.academique@fst-demo.test'))->get("/{$page}")->assertOk();
    }

    $feuille = FeuilleNotes::query()->whereHas('programmeMatiere.affectations.enseignant', fn ($q) => $q->where('email', 'rim.ben.youssef@fst-demo.test'))->firstOrFail();

    foreach (['dashboard', 'mes-affectations', 'mes-etudiants', 'feuilles', "feuilles/{$feuille->id}"] as $page) {
        $this->actingAs($compte('rim.ben.youssef@fst-demo.test'))->get("/{$page}")->assertOk();
    }

    foreach (['dashboard', 'mes-notes', 'mon-dossier', 'mon-parcours'] as $page) {
        $this->actingAs($etudiant->user)->get("/{$page}")->assertOk();
    }
});

it('refuses to run without a password', function (): void {
    config(['scolarite.demo.mot_de_passe' => null]);

    $this->artisan('demo:populate')->assertFailed();
    expect(Etudiant::query()->count())->toBe(0);
});
