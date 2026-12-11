<?php

use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\User;
use App\Services\StatistiquesService;
use Livewire\Livewire;

dataset('pages_admin', [
    'étudiants' => ['etudiants.index'],
    'matières' => ['matieres.index'],
    'notes' => ['notes.index'],
    'programmes' => ['programmes.index'],
]);

it('lets an administrator open every management page', function (string $route): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route($route))->assertOk();
})->with('pages_admin');

it('lets an administrator open the detail pages', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('etudiants.show', Etudiant::factory()->create()))->assertOk();
    $this->get(route('matieres.show', Matiere::factory()->create()))->assertOk();
    $this->get(route('programmes.show', Programme::factory()->create()))->assertOk();
});

it('returns 404 for unknown detail pages', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/etudiants/999999')->assertNotFound();
    $this->get('/matieres/999999')->assertNotFound();
    $this->get('/programmes/999999')->assertNotFound();
});

it('forbids teachers and students from the management pages', function (string $route, string $etat): void {
    $this->actingAs(User::factory()->{$etat}()->create());

    $this->get(route($route))->assertForbidden();
})->with('pages_admin')->with(['enseignant', 'etudiant']);

it('redirects guests to the login page', function (string $route): void {
    $this->get(route($route))->assertRedirect(route('login'));
})->with('pages_admin');

it('shows the dashboard counters to an administrator', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    Etudiant::factory()->count(2)->create();

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Étudiants')
        ->assertSee('Notes par type')
        ->assertDontSee('Accès restreint');
});

it('counts the items that need administrative action', function (): void {
    Matiere::factory()->create(['coefficient' => null]);
    Matiere::factory()->create(['coefficient' => 2]);
    Note::factory()->create();
    Etudiant::factory()->count(2)->create();
    Programme::factory()->brouillon()->create();
    Programme::factory()->create();

    expect(app(StatistiquesService::class)->tableauDeBord()['a_traiter'])->toBe([
        'matieres_sans_coefficient' => 1,
        'etudiants_sans_note' => 2,
        'programmes_brouillon' => 1,
    ]);

    $this->actingAs(User::factory()->admin()->create());
    $this->get(route('dashboard'))->assertOk()->assertSee('À traiter')->assertSee('Matières sans coefficient');
});

it('shows a restricted-access notice instead of statistics to an account without any role', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Accès restreint')
        ->assertDontSee('Notes par type');
});

it('shows students their own space instead of statistics', function (): void {
    $this->actingAs(User::factory()->etudiant()->create());

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('mon-dossier'))
        ->assertDontSee('Notes par type');
});

it('forbids non-administrators from the management components themselves', function (string $composant, string $etat): void {
    $this->actingAs(User::factory()->{$etat}()->create());

    Livewire::test($composant)->assertForbidden();
})->with([
    'étudiants' => ['pages::etudiants.index'],
    'matières' => ['pages::matieres.index'],
    'notes' => ['pages::notes.index'],
    'programmes' => ['pages::programmes.index'],
])->with(['enseignant', 'etudiant']);
