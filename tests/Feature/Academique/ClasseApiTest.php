<?php

use App\Enums\Role;
use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\JournalAudit;
use App\Models\Programme;
use App\Models\User;
use App\Services\InscriptionService;
use Illuminate\Validation\ValidationException;

function gestionnaireClasses(): User
{
    return User::factory()->avecRoles(Role::AdminAcademique)->create();
}

it('creates a class, attaches a validated programme and journals it', function (): void {
    $programme = Programme::factory()->create();
    $this->actingAs(gestionnaireClasses());

    $this->postJson(route('api.classes.store'), ['code' => '  L1-INFO  A ', 'nom' => 'Licence 1 info A', 'programme_id' => $programme->id])
        ->assertCreated()
        ->assertJsonPath('data.code', 'L1-INFO A')
        ->assertJsonPath('data.actif', true)
        ->assertJsonPath('data.programme_id', $programme->id)
        ->assertJsonPath('data.effectif', 0);

    $classe = Classe::query()->where('code', 'L1-INFO A')->firstOrFail();
    expect(JournalAudit::query()->where('cible_type', 'classes')->where('cible_id', $classe->id)->pluck('action')->all())
        ->toEqualCanonicalizing(['classe.creee', 'classe.programme_rattache']);
});

it('validates class input and never creates years or programmes as a side effect', function (): void {
    Classe::factory()->create(['code' => 'GL-1']);
    $brouillon = Programme::factory()->brouillon()->create();
    $this->actingAs(gestionnaireClasses());
    $programmes = Programme::query()->count();
    $annees = AnneeUniversitaire::query()->count();

    $this->postJson(route('api.classes.store'), ['code' => 'gl-1', 'nom' => 'Doublon'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson(route('api.classes.store'), ['code' => '   ', 'nom' => ''])->assertUnprocessable()->assertJsonValidationErrors(['code', 'nom']);
    $this->postJson(route('api.classes.store'), ['code' => str_repeat('A', 31), 'nom' => 'X'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson(route('api.classes.store'), ['code' => '<script>', 'nom' => 'X'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson(route('api.classes.store'), ['code' => 'B1', 'nom' => 'X', 'programme_id' => $brouillon->id])->assertUnprocessable()->assertJsonValidationErrors('programme_id');
    $this->postJson(route('api.classes.store'), ['code' => 'B2', 'nom' => 'X', 'programme_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('programme_id');
    $this->postJson(route('api.classes.store'), ['code' => 'B3', 'nom' => 'X', 'actif' => false])->assertUnprocessable()->assertJsonValidationErrors('actif');

    expect(Classe::query()->count())->toBe(1)
        ->and(Programme::query()->count())->toBe($programmes)
        ->and(AnneeUniversitaire::query()->count())->toBe($annees);
});

it('updates code and name, keeps history and refuses a programme change once students exist', function (): void {
    $ancien = Programme::factory()->create();
    $nouveau = Programme::factory()->create();
    $classe = Classe::factory()->create(['code' => 'C1', 'programme_id' => $ancien->id]);
    $inscription = app(InscriptionService::class)->inscrire(Etudiant::factory()->create(), ['classe_id' => $classe->id, 'annee_universitaire_id' => $ancien->annee_universitaire_id]);
    $this->actingAs(gestionnaireClasses());

    $this->patchJson(route('api.classes.update', $classe), ['nom' => 'Nouveau nom'])
        ->assertOk()->assertJsonPath('data.nom', 'Nouveau nom')->assertJsonPath('data.code', 'C1');

    $this->patchJson(route('api.classes.update', $classe), ['programme_id' => $nouveau->id])
        ->assertUnprocessable()->assertJsonValidationErrors('programme_id');
    $this->patchJson(route('api.classes.update', $classe), ['programme_id' => null])
        ->assertUnprocessable()->assertJsonValidationErrors('programme_id');

    expect($classe->fresh()->programme_id)->toBe($ancien->id)
        ->and($inscription->fresh()->programme_id)->toBe($ancien->id)
        ->and(JournalAudit::query()->where('action', 'classe.modifiee')->first()?->details)->toBe(['champs' => ['nom']]);
});

it('allows a first programme attachment and a change on an empty class', function (): void {
    $a = Programme::factory()->create();
    $b = Programme::factory()->create();
    $classe = Classe::factory()->create();
    $this->actingAs(gestionnaireClasses());

    $this->putJson(route('api.classes.update', $classe), ['code' => $classe->code, 'nom' => $classe->nom, 'programme_id' => $a->id])->assertOk();
    $this->putJson(route('api.classes.update', $classe), ['code' => $classe->code, 'nom' => $classe->nom, 'programme_id' => $b->id])->assertOk()
        ->assertJsonPath('data.programme_id', $b->id);
});

it('archives only a class without active registrations and refuses new registrations once archived', function (): void {
    $programme = Programme::factory()->create();
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);
    $inscription = app(InscriptionService::class)->inscrire(Etudiant::factory()->create(), ['classe_id' => $classe->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]);
    $this->actingAs(gestionnaireClasses());

    $this->postJson(route('api.classes.statut', $classe), ['actif' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('actif');

    app(InscriptionService::class)->cloturer($inscription, StatutInscription::Terminee);

    $this->postJson(route('api.classes.statut', $classe), ['actif' => false])->assertOk()->assertJsonPath('data.actif', false);

    expect(fn () => app(InscriptionService::class)->inscrire(Etudiant::factory()->create(), ['classe_id' => $classe->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]))
        ->toThrow(ValidationException::class);

    $this->postJson(route('api.classes.statut', $classe), ['actif' => true])->assertOk()->assertJsonPath('data.actif', true);

    expect(Classe::query()->whereKey($classe->id)->exists())->toBeTrue()
        ->and(Inscription::query()->where('classe_id', $classe->id)->count())->toBe(1)
        ->and(JournalAudit::query()->whereIn('action', ['classe.archivee', 'classe.reactivee'])->count())->toBe(2);
});

it('offers no delete endpoint', function (): void {
    $classe = Classe::factory()->create();

    $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/classes/{$classe->id}")->assertMethodNotAllowed();
});

it('lets registrars read classes but not manage them, and refuses other roles entirely', function (): void {
    $classe = Classe::factory()->create(['nom' => 'Intact']);

    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    $this->getJson(route('api.classes.show', $classe))->assertOk()->assertJsonPath('data.effectif', 0);
    $this->postJson(route('api.classes.store'), ['code' => 'X', 'nom' => 'X'])->assertForbidden();
    $this->patchJson(route('api.classes.update', $classe), ['nom' => 'Piraté'])->assertForbidden();
    $this->postJson(route('api.classes.statut', $classe), ['actif' => false])->assertForbidden();

    foreach ([Role::SuperAdmin, Role::Coordinateur, Role::Enseignant, Role::Etudiant] as $role) {
        $this->actingAs(User::factory()->avecRoles($role)->create());
        $this->getJson(route('api.classes.show', $classe))->assertForbidden();
        $this->patchJson(route('api.classes.update', $classe), ['nom' => 'Piraté'])->assertForbidden();
        $this->postJson(route('api.classes.statut', $classe), ['actif' => false])->assertForbidden();
    }

    expect($classe->fresh()->nom)->toBe('Intact')->and($classe->fresh()->actif)->toBeTrue();
});
