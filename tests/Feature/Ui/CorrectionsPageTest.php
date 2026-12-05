<?php

use App\Enums\Niveau;
use App\Enums\Role;
use App\Enums\StatutCorrection;
use App\Enums\StatutDonnees;
use App\Models\CorrectionDonnees;
use App\Models\Programme;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\CorrectionDonneesService;
use App\Services\RoleService;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/**
 * @return array{0: Programme, 1: UniteEnseignement}
 */
function pageCorrBrouillon(string $code = 'UEF110'): array
{
    $programme = Programme::factory()->brouillon()->create(['niveau' => Niveau::L1]);
    $unite = UniteEnseignement::factory()->create([
        'programme_id' => $programme->id, 'code' => $code, 'semestre' => 1, 'coefficient' => null,
        'statut_donnees' => StatutDonnees::AConfirmer, 'anomalies' => ['COEFFICIENT_UE_ABSENT'],
        'valeurs_importees' => ['coefficient' => null],
    ]);

    return [$programme, $unite];
}

function pageCorrCle(UniteEnseignement $unite): string
{
    return "unite:{$unite->id}:COEFFICIENT_UE_ABSENT";
}

function pageCorrCoordinateur(Programme $programme): User
{
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    app(RoleService::class)->coordonner($coordinateur, $programme);

    return $coordinateur;
}

function pageCorrProposee(Programme $programme, UniteEnseignement $unite): CorrectionDonnees
{
    return app(CorrectionDonneesService::class)->proposer($programme, [
        'cible_type' => 'unite', 'cible_id' => $unite->id, 'champ' => 'coefficient', 'valeur_proposee' => '2', 'motif' => 'Fiche §6.2',
    ]);
}

it('runs the whole workflow from the interface: detect, propose, review, apply, history', function (): void {
    $this->actingAs($admin = User::factory()->admin()->create());
    [$programme, $unite] = pageCorrBrouillon();

    $this->get(route('corrections.index'))->assertOk()->assertSee('Anomalies et corrections')->assertSee('Le coefficient de l\'UE n\'apparaît pas dans la fiche.');

    Livewire::test('pages::corrections.index')
        ->assertSet('compteurs.a_traiter', 1)
        ->call('ouvrirProposition', pageCorrCle($unite))
        ->assertSet('champ', 'coefficient')
        ->set('valeur_proposee', '2')
        ->call('verifierProposition')->assertHasErrors(['motif'])
        ->set('motif', 'Coefficient lu au tableau §6.2.')->set('reference_source', 'Fiche UE, §6.2')
        ->call('verifierProposition')->assertHasNoErrors()->assertSet('confirmation', true)
        ->assertSee('Confirmer la proposition');

    expect(CorrectionDonnees::query()->count())->toBe(0);

    Livewire::test('pages::corrections.index')
        ->call('ouvrirProposition', pageCorrCle($unite))
        ->set('valeur_proposee', '2')->set('motif', 'Coefficient lu au tableau §6.2.')
        ->call('verifierProposition')->call('proposer')
        ->assertRedirect(route('corrections.show', CorrectionDonnees::query()->firstOrFail()));

    $correction = CorrectionDonnees::query()->firstOrFail();

    $page = Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->assertSee('Correction n° '.$correction->id)->assertSee('Soumettre à la revue')
        ->call('demander', 'soumettre')->call('confirmer')
        ->call('demander', 'rejeter')->call('confirmer')->assertHasErrors(['motif_decision'])
        ->call('demander', 'approuver')->set('motif_decision', 'Conforme à la fiche.')->call('confirmer')
        ->assertSee('Appliquer')
        ->call('demander', 'appliquer')->call('confirmer');

    $page->assertSee('Appliquée')->assertSee('données de l\'élément vérifiées', false)->assertSee('Conforme à la fiche.');

    expect($correction->fresh()->statut)->toBe(StatutCorrection::Appliquee)
        ->and($unite->fresh()->coefficient)->toBe('2.00')
        ->and($unite->fresh()->statut_donnees)->toBe(StatutDonnees::Verifie);

    Livewire::test('pages::corrections.index')->assertSet('compteurs.a_traiter', 0)->assertSet('compteurs.en_attente', 0);
});

it('shows a conflict instead of a success when the value changed in the meantime', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    [$programme, $unite] = pageCorrBrouillon();
    $service = app(CorrectionDonneesService::class);
    $correction = $service->approuver($service->soumettre(pageCorrProposee($programme, $unite)));
    DB::table('unites_enseignement')->where('id', $unite->id)->update(['coefficient' => 4]);

    Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->call('demander', 'appliquer')->call('confirmer')
        ->assertSee('Conflit : correction non appliquée')
        ->assertDontSee("demander('appliquer')", false);

    expect($correction->fresh()->statut)->toBe(StatutCorrection::Conflit)
        ->and($unite->fresh()->coefficient)->toBe('4.00');
});

it('gives each role exactly its access to the pages', function (Role $role, int $liste, int $fiche): void {
    [$programme, $unite] = pageCorrBrouillon();
    $this->actingAs(User::factory()->admin()->create());
    $correction = pageCorrProposee($programme, $unite);

    $this->actingAs(User::factory()->avecRoles($role)->create());

    $this->get(route('corrections.index'))->assertStatus($liste);
    $this->get(route('corrections.show', $correction))->assertStatus($fiche);
})->with([
    'super admin without academic role' => [Role::SuperAdmin, 403, 403],
    'academic admin' => [Role::AdminAcademique, 200, 200],
    'registrar' => [Role::Scolarite, 403, 403],
    'coordinator of another programme' => [Role::Coordinateur, 200, 403],
    'teacher' => [Role::Enseignant, 403, 403],
    'student' => [Role::Etudiant, 403, 403],
]);

it('limits a coordinator to assigned programmes and never lets them decide or apply', function (): void {
    [$mien, $uniteMienne] = pageCorrBrouillon('UEF110');
    [$autre, $uniteAutre] = pageCorrBrouillon('UEF999');
    $coordinateur = pageCorrCoordinateur($mien);

    $this->actingAs(User::factory()->admin()->create());
    $correctionAutre = pageCorrProposee($autre, $uniteAutre);

    $this->actingAs($coordinateur);
    $this->get(route('corrections.show', $correctionAutre))->assertForbidden();

    Livewire::test('pages::corrections.index')
        ->assertSee('UEF110')->assertDontSee('UEF999')
        ->call('ouvrirProposition', pageCorrCle($uniteAutre))->assertNotFound();

    Livewire::test('pages::corrections.index')
        ->call('ouvrirProposition', pageCorrCle($uniteMienne))
        ->set('valeur_proposee', '3')->set('motif', 'Fiche §6.2')
        ->call('verifierProposition')->call('proposer');

    $correction = CorrectionDonnees::query()->where('programme_id', $mien->id)->firstOrFail();

    Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->assertSee('Soumettre à la revue')->assertDontSee('Approuver')
        ->call('demander', 'approuver')->assertForbidden();

    Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->call('demander', 'appliquer')->assertForbidden();

    Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->call('demander', 'soumettre')->call('confirmer');

    expect($correction->fresh()->statut)->toBe(StatutCorrection::EnRevue)
        ->and($uniteMienne->fresh()->coefficient)->toBeNull();
});

it('hides the decision from the author when double validation is required', function (): void {
    config(['scolarite.corrections.double_validation' => true]);
    $this->actingAs(User::factory()->admin()->create());
    [$programme, $unite] = pageCorrBrouillon();
    $correction = app(CorrectionDonneesService::class)->soumettre(pageCorrProposee($programme, $unite));

    Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->assertDontSee('Approuver')
        ->call('demander', 'approuver')->assertForbidden();

    $this->actingAs(User::factory()->avecRoles(Role::AdminAcademique)->create());

    Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->call('demander', 'approuver')->call('confirmer');

    expect($correction->fresh()->statut)->toBe(StatutCorrection::Approuvee);
});

it('refuses tampering with the locked action and offers no action on terminal corrections', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    [$programme, $unite] = pageCorrBrouillon();
    $correction = app(CorrectionDonneesService::class)->annuler(pageCorrProposee($programme, $unite));

    Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->assertDontSee('Soumettre à la revue')
        ->call('demander', 'supprimer')->assertNotFound();

    Livewire::test('pages::corrections.show', ['correction' => $correction])
        ->set('action', 'appliquer');
})->throws(CannotUpdateLockedPropertyException::class);

it('shows the menu entry and the programme link only to accounts that can see corrections', function (): void {
    [$programme] = pageCorrBrouillon();

    $this->actingAs(User::factory()->admin()->create());
    $this->get(route('dashboard'))->assertSee('Anomalies et corrections');
    $this->get(route('programmes.show', $programme))->assertSee(route('corrections.index', ['programme' => $programme->id]), false);

    $this->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());
    $this->get(route('dashboard'))->assertDontSee('Anomalies et corrections');
});
