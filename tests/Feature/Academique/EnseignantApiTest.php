<?php

use App\Enums\Role;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\JournalAudit;
use App\Models\User;

function gestionnaireEnseignants(): User
{
    return User::factory()->avecRoles(Role::AdminAcademique)->create();
}

// Comportement changé volontairement (provisionnement automatique) : la fiche est créée avec UN compte enseignant
// lié, en attente d'activation, et les deux opérations sont journalisées.
it('creates a teacher profile with a linked teacher account pending activation, and journals it', function (): void {
    $this->actingAs(gestionnaireEnseignants());
    $comptes = User::query()->count();

    $this->postJson(route('api.enseignants.store'), ['nom' => '  Ben  Salah ', 'prenom' => 'Amel', 'email' => ' Amel.BenSalah@Univ.TN '])
        ->assertCreated()
        ->assertJsonPath('data.nom', 'Ben Salah')
        ->assertJsonPath('data.email', 'amel.bensalah@univ.tn')
        ->assertJsonPath('data.compte_lie', true)
        ->assertJsonPath('data.actif', true)
        ->assertJsonPath('data.affectations_en_cours', 0);

    $enseignant = Enseignant::query()->with('user')->where('email', 'amel.bensalah@univ.tn')->firstOrFail();
    expect(User::query()->count())->toBe($comptes + 1)
        ->and($enseignant->user->email)->toBe('amel.bensalah@univ.tn')
        ->and($enseignant->user->roles())->toBe([Role::Enseignant])
        ->and($enseignant->user->active_le)->toBeNull()
        ->and(JournalAudit::query()->where('action', 'enseignant.cree')->where('cible_id', $enseignant->id)->exists())->toBeTrue()
        ->and(JournalAudit::query()->where('action', 'compte.provisionne')->where('cible_id', $enseignant->id)->exists())->toBeTrue();
});

it('validates teacher input, duplicate e-mails and protected fields', function (): void {
    Enseignant::factory()->create(['email' => 'pris@univ.tn']);
    $compte = User::factory()->avecRoles(Role::Enseignant)->create();
    $this->actingAs(gestionnaireEnseignants());

    $this->postJson(route('api.enseignants.store'), ['nom' => 'A', 'prenom' => 'B', 'email' => 'PRIS@univ.tn'])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson(route('api.enseignants.store'), ['nom' => ' ', 'prenom' => '', 'email' => 'pas-un-email'])->assertUnprocessable()->assertJsonValidationErrors(['nom', 'prenom', 'email']);
    $this->postJson(route('api.enseignants.store'), ['nom' => str_repeat('a', 101), 'prenom' => 'B', 'email' => 'x@univ.tn'])->assertUnprocessable()->assertJsonValidationErrors('nom');
    $this->postJson(route('api.enseignants.store'), ['nom' => 'A', 'prenom' => 'B', 'email' => 'y@univ.tn', 'user_id' => $compte->id])->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $this->postJson(route('api.enseignants.store'), ['nom' => 'A', 'prenom' => 'B', 'email' => 'z@univ.tn', 'actif' => false])->assertUnprocessable()->assertJsonValidationErrors('actif');

    expect(Enseignant::query()->count())->toBe(1);
});

it('updates the profile without touching the linked account or the assignments', function (): void {
    $compte = User::factory()->avecRoles(Role::Enseignant)->create(['email' => 'connexion@univ.tn', 'name' => 'Compte']);
    $enseignant = Enseignant::factory()->create(['email' => 'fiche@univ.tn']);
    $enseignant->forceFill(['user_id' => $compte->id])->save();
    $affectation = AffectationEnseignant::factory()->create(['enseignant_id' => $enseignant->id]);
    $this->actingAs(gestionnaireEnseignants());

    $this->patchJson(route('api.enseignants.update', $enseignant), ['email' => 'nouvelle@univ.tn'])
        ->assertOk()->assertJsonPath('data.email', 'nouvelle@univ.tn')->assertJsonPath('data.compte_lie', true);
    $this->patchJson(route('api.enseignants.update', $enseignant), ['user_id' => User::factory()->create()->id])->assertUnprocessable()->assertJsonValidationErrors('user_id');

    expect($compte->fresh()->email)->toBe('connexion@univ.tn')
        ->and($enseignant->fresh()->user_id)->toBe($compte->id)
        ->and($affectation->fresh()->enseignant_id)->toBe($enseignant->id)
        ->and(JournalAudit::query()->where('action', 'enseignant.modifie')->first()?->details)->toBe(['champs' => ['email']]);
});

it('refuses deactivation while assignments are current or upcoming, never closing them', function (): void {
    $compte = User::factory()->avecRoles(Role::Enseignant)->create();
    $enseignant = Enseignant::factory()->create();
    $enseignant->forceFill(['user_id' => $compte->id])->save();
    $enCours = AffectationEnseignant::factory()->create(['enseignant_id' => $enseignant->id, 'date_debut' => '2020-09-01', 'date_fin' => null]);
    $this->actingAs(gestionnaireEnseignants());

    $this->postJson(route('api.enseignants.statut', $enseignant), ['actif' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('actif');
    expect($enCours->fresh()->date_fin)->toBeNull();

    $enCours->update(['date_fin' => '2021-06-30']);

    $this->postJson(route('api.enseignants.statut', $enseignant), ['actif' => false])->assertOk()->assertJsonPath('data.actif', false);
    expect($compte->fresh()->actif)->toBeTrue()
        ->and($enseignant->fresh()->user_id)->toBe($compte->id)
        ->and(AffectationEnseignant::query()->where('enseignant_id', $enseignant->id)->count())->toBe(1);

    $this->postJson(route('api.enseignants.statut', $enseignant), ['actif' => true])->assertOk()->assertJsonPath('data.actif', true);
    expect(JournalAudit::query()->whereIn('action', ['enseignant.desactive', 'enseignant.active'])->count())->toBe(2);
});

it('keeps the e-mail out of the public teacher list and offers no delete route', function (): void {
    $enseignant = Enseignant::factory()->create();
    $this->actingAs(gestionnaireEnseignants());

    $this->getJson(route('api.enseignants.index'))->assertOk()->assertJsonMissingPath('data.0.email');
    $this->getJson(route('api.enseignants.show', $enseignant))->assertOk()->assertJsonPath('data.email', $enseignant->email)
        ->assertJsonMissingPath('data.user_id');
    $this->deleteJson("/api/enseignants/{$enseignant->id}")->assertMethodNotAllowed();
});

it('lets registrars read teacher profiles only, and refuses every other role', function (): void {
    $enseignant = Enseignant::factory()->create(['nom' => 'Intact']);

    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    $this->getJson(route('api.enseignants.show', $enseignant))->assertOk();
    $this->postJson(route('api.enseignants.store'), ['nom' => 'X', 'prenom' => 'Y', 'email' => 'x@univ.tn'])->assertForbidden();
    $this->patchJson(route('api.enseignants.update', $enseignant), ['nom' => 'Piraté'])->assertForbidden();
    $this->postJson(route('api.enseignants.statut', $enseignant), ['actif' => false])->assertForbidden();

    foreach ([Role::SuperAdmin, Role::Coordinateur, Role::Enseignant, Role::Etudiant] as $role) {
        $this->actingAs(User::factory()->avecRoles($role)->create());
        $this->getJson(route('api.enseignants.show', $enseignant))->assertForbidden();
        $this->postJson(route('api.enseignants.store'), ['nom' => 'X', 'prenom' => 'Y', 'email' => 'x@univ.tn'])->assertForbidden();
        $this->patchJson(route('api.enseignants.update', $enseignant), ['nom' => 'Piraté'])->assertForbidden();
        $this->postJson(route('api.enseignants.statut', $enseignant), ['actif' => false])->assertForbidden();
    }

    expect($enseignant->fresh()->nom)->toBe('Intact')->and($enseignant->fresh()->actif)->toBeTrue()
        ->and(Enseignant::query()->count())->toBe(1);
});
