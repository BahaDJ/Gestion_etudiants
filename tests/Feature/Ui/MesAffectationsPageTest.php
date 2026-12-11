<?php

use App\Enums\Role;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\User;
use App\Services\CompteEnseignantService;

it('shows a linked teacher only their own assignments', function (): void {
    $moi = User::factory()->enseignant()->create();
    $fiche = Enseignant::factory()->create();
    app(CompteEnseignantService::class)->lier($fiche, $moi);
    $mienne = AffectationEnseignant::factory()->create(['enseignant_id' => $fiche->id]);
    $autre = AffectationEnseignant::factory()->create();

    $this->actingAs($moi)->get(route('mes-affectations'))
        ->assertOk()
        ->assertSee($mienne->programmeMatiere->matiere->intitule)
        ->assertDontSee($autre->programmeMatiere->matiere->intitule);
});

it('explains the missing link to an unlinked or inactive teacher', function (): void {
    $this->actingAs(User::factory()->enseignant()->create())->get(route('mes-affectations'))
        ->assertOk()->assertSee('Aucune fiche enseignant active');

    $inactif = User::factory()->enseignant()->create();
    app(CompteEnseignantService::class)->lier(Enseignant::factory()->create(['actif' => false]), $inactif);
    $this->actingAs($inactif)->get(route('mes-affectations'))
        ->assertOk()->assertSee('Aucune fiche enseignant active');
});

it('refuses the teacher area to accounts without the teacher role', function (string $etat): void {
    $this->actingAs(User::factory()->{$etat}()->create())->get(route('mes-affectations'))->assertForbidden();
})->with(['admin', 'etudiant']);

it('links each role to its own areas from the dashboard and the sidebar', function (): void {
    $this->actingAs(User::factory()->enseignant()->create())->get(route('dashboard'))
        ->assertOk()->assertSee(route('mes-affectations'))->assertDontSee('Accès restreint');

    $this->actingAs(User::factory()->avecRoles(Role::Coordinateur)->create())->get(route('dashboard'))
        ->assertOk()->assertSee(route('programmes.index'))->assertDontSee('Accès restreint');

    $this->actingAs(User::factory()->avecRoles(Role::SuperAdmin)->create())->get(route('dashboard'))
        ->assertOk()->assertSee(route('utilisateurs.index'))->assertDontSee('Accès restreint');

    $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
        ->assertOk()->assertDontSee(route('mes-affectations'));
});
