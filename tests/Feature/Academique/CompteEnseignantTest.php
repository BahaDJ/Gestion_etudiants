<?php

use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\JournalAudit;
use App\Models\User;
use App\Services\CompteEnseignantService;
use Illuminate\Validation\ValidationException;

function comptes(): CompteEnseignantService
{
    return app(CompteEnseignantService::class);
}

it('links a teacher account once, only with the teacher role, and journals it', function (): void {
    $enseignant = Enseignant::factory()->create();
    $compte = User::factory()->enseignant()->create();

    expect(fn () => comptes()->lier($enseignant, User::factory()->admin()->create()))->toThrow(ValidationException::class);

    comptes()->lier($enseignant, $compte);

    expect($enseignant->refresh()->user_id)->toBe($compte->id)
        ->and($compte->enseignant?->id)->toBe($enseignant->id)
        ->and(fn () => comptes()->lier(Enseignant::factory()->create(), $compte))->toThrow(ValidationException::class)
        ->and(fn () => comptes()->lier($enseignant, User::factory()->enseignant()->create()))->toThrow(ValidationException::class)
        ->and(JournalAudit::query()->where('action', 'enseignant.compte_lie')->count())->toBe(1);

    comptes()->delier($enseignant);
    expect($enseignant->refresh()->user_id)->toBeNull();
});

it('enforces one teacher profile per account in the database and never mass-assigns user_id', function (): void {
    $compte = User::factory()->enseignant()->create();
    Enseignant::factory()->create()->forceFill(['user_id' => $compte->id])->save();

    expect(sqlState(fn () => Enseignant::factory()->create()->forceFill(['user_id' => $compte->id])->save()))->toBe('23505')
        ->and((new Enseignant(['user_id' => $compte->id]))->user_id)->toBeNull();
});

it('unlinks the profile without deleting it when the account is deleted', function (): void {
    $compte = User::factory()->enseignant()->create();
    $enseignant = Enseignant::factory()->create();
    comptes()->lier($enseignant, $compte);

    $compte->delete();

    expect($enseignant->refresh()->user_id)->toBeNull();
});

it('shows a teacher only their own assignments', function (): void {
    $moi = User::factory()->enseignant()->create();
    $ficheMoi = Enseignant::factory()->create();
    comptes()->lier($ficheMoi, $moi);
    $mienne = AffectationEnseignant::factory()->create(['enseignant_id' => $ficheMoi->id]);
    AffectationEnseignant::factory()->create();

    $this->actingAs($moi)->getJson(route('api.mes-affectations'))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mienne->id);

    // Les routes d'administration restent interdites à un enseignant.
    $this->getJson(route('api.affectations.index', $mienne->programme_matiere_id))->assertForbidden();
    $this->getJson(route('api.etudiants.index'))->assertForbidden();
});

it('refuses the teacher area to unlinked, inactive and non-teacher accounts', function (): void {
    $this->actingAs(User::factory()->enseignant()->create())->getJson(route('api.mes-affectations'))->assertForbidden();

    $inactif = User::factory()->enseignant()->create();
    comptes()->lier(Enseignant::factory()->create(['actif' => false]), $inactif);
    $this->actingAs($inactif)->getJson(route('api.mes-affectations'))->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())->getJson(route('api.mes-affectations'))->assertForbidden();
    $this->actingAs(User::factory()->etudiant()->create())->getJson(route('api.mes-affectations'))->assertForbidden();
});

it('links accounts through the API for administrators only', function (): void {
    $enseignant = Enseignant::factory()->create();
    $compte = User::factory()->enseignant()->create();

    $this->actingAs($compte)->putJson(route('api.enseignants.compte.lier', $enseignant), ['user_id' => $compte->id])->assertForbidden();

    $this->actingAs(User::factory()->admin()->create());
    $this->putJson(route('api.enseignants.compte.lier', $enseignant), ['user_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors(['user_id']);
    $this->putJson(route('api.enseignants.compte.lier', $enseignant), ['user_id' => $compte->id])->assertOk()->assertJsonPath('data.compte_lie', true);
    $this->deleteJson(route('api.enseignants.compte.delier', $enseignant))->assertOk()->assertJsonPath('data.compte_lie', false);
});
