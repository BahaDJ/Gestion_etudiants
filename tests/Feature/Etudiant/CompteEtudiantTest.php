<?php

use App\Enums\Role;
use App\Models\Etudiant;
use App\Models\JournalAudit;
use App\Models\User;
use App\Services\CompteEtudiantService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function comptesEtudiants(): CompteEtudiantService
{
    return app(CompteEtudiantService::class);
}

it('links a student account once, journals it, and unlinks without touching the record', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $etudiant = Etudiant::factory()->create();
    $compte = User::factory()->etudiant()->create();

    comptesEtudiants()->lier($etudiant, $compte);
    comptesEtudiants()->lier($etudiant, $compte); // idempotent : pas de seconde entrée de journal

    expect($etudiant->fresh()->user_id)->toBe($compte->id)
        ->and($compte->etudiant->id)->toBe($etudiant->id)
        ->and(JournalAudit::query()->where('action', 'etudiant.compte_lie')->count())->toBe(1);

    comptesEtudiants()->delier($etudiant);

    expect($etudiant->fresh()->user_id)->toBeNull()
        ->and(Etudiant::query()->whereKey($etudiant->id)->exists())->toBeTrue()
        ->and(JournalAudit::query()->where('action', 'etudiant.compte_delie')->count())->toBe(1);
});

it('refuses accounts without the student role, replacing a link, and sharing an account', function (): void {
    $etudiant = Etudiant::factory()->create();

    expect(fn () => comptesEtudiants()->lier($etudiant, User::factory()->enseignant()->create()))->toThrow(ValidationException::class);

    $premier = User::factory()->etudiant()->create();
    comptesEtudiants()->lier($etudiant, $premier);
    expect(fn () => comptesEtudiants()->lier($etudiant, User::factory()->etudiant()->create()))->toThrow(ValidationException::class);
    expect(fn () => comptesEtudiants()->lier(Etudiant::factory()->create(), $premier))->toThrow(ValidationException::class);
    expect($etudiant->fresh()->user_id)->toBe($premier->id);
});

it('protects the link in the database', function (): void {
    $compte = User::factory()->etudiant()->create();
    $etudiant = Etudiant::factory()->create();
    comptesEtudiants()->lier($etudiant, $compte);

    // Unicité : une seconde fiche ne peut pas porter le même compte, même en écriture directe.
    expect(sqlState(fn () => Etudiant::factory()->create()->forceFill(['user_id' => $compte->id])->save()))->toBe('23505');

    // La suppression du compte délie la fiche sans la supprimer.
    $compte->delete();
    expect($etudiant->fresh()->user_id)->toBeNull();
});

it('never mass-assigns the account link', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $compte = User::factory()->etudiant()->create();

    $this->postJson(route('api.etudiants.store'), [
        'classe_id' => Etudiant::factory()->create()->classe_id, 'nom' => 'Ben Ali', 'prenom' => 'Sami',
        'email' => 'sami@example.com', 'user_id' => $compte->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['user_id']);

    expect((new Etudiant)->isFillable('user_id'))->toBeFalse();
});

it('links an account from the student page with confirmation', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $etudiant = Etudiant::factory()->create();
    $compte = User::factory()->etudiant()->create(['name' => 'Compte Sami']);

    Livewire::test('pages::etudiants.compte', ['etudiant' => $etudiant])
        ->assertSee('Compte Sami')
        ->call('demanderLiaison')->assertHasErrors('user_id')
        ->set('user_id', (string) $compte->id)->call('demanderLiaison')->assertHasNoErrors()
        ->call('lier')
        ->assertSee('Compte lié');

    expect($etudiant->fresh()->user_id)->toBe($compte->id);

    Livewire::test('pages::etudiants.compte', ['etudiant' => $etudiant])->call('delier');
    expect($etudiant->fresh()->user_id)->toBeNull();
});

it('refuses the account panel to roles that cannot view students', function (Role $role): void {
    $this->actingAs(User::factory()->avecRoles($role)->create());

    Livewire::test('pages::etudiants.compte', ['etudiant' => Etudiant::factory()->create()])->assertForbidden();
})->with([Role::Coordinateur, Role::Enseignant, Role::Etudiant, Role::SuperAdmin]);

it('lets the registrar see the link but not choose an account, which needs account access', function (): void {
    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    $etudiant = Etudiant::factory()->create();
    $compte = User::factory()->etudiant()->create(['name' => 'Compte Prive']);

    Livewire::test('pages::etudiants.compte', ['etudiant' => $etudiant])
        ->assertOk()->assertDontSee('Compte Prive')
        ->set('user_id', (string) $compte->id)->call('lier')->assertForbidden();

    expect($etudiant->fresh()->user_id)->toBeNull();
});
