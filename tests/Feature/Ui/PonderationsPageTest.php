<?php

use App\Enums\Role;
use App\Enums\StatutEvaluation;
use App\Models\JournalAudit;
use App\Models\Note;
use App\Models\ProgrammeMatiere;
use App\Models\User;
use Livewire\Livewire;

function poidsDe(ProgrammeMatiere $configuration): array
{
    return $configuration->fresh()->regles()->with('composante')->get()
        ->mapWithKeys(fn ($regle): array => [$regle->composante->code => $regle->poids])->all();
}

it('defines verified weights from the programme page and journals them', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $configuration = ProgrammeMatiere::factory()->create();

    Livewire::test('pages::programmes.ponderations')
        ->call('ouvrir', $configuration->id)
        ->assertSet('statut', $configuration->evaluation_statut->value)
        ->set('poids.CONTROLE_CONTINU', '30,5')
        ->set('poids.EXAMEN_FINAL', '69.5')
        ->assertSet('total', 10000)
        ->set('statut', 'verifie')
        ->call('enregistrer')
        ->assertHasNoErrors()
        ->assertDispatched('programme-modifie');

    expect(poidsDe($configuration))->toBe(['CONTROLE_CONTINU' => '30.50', 'EXAMEN_FINAL' => '69.50'])
        ->and($configuration->fresh()->evaluation_statut)->toBe(StatutEvaluation::Verifie);

    $entree = JournalAudit::query()->where('action', 'programme.ponderations_definies')->sole();
    expect($entree->cible_id)->toBe($configuration->unite->programme_id)
        ->and($entree->details['poids'])->toEqual(['CONTROLE_CONTINU' => '30.50', 'EXAMEN_FINAL' => '69.50']);

    // Réouverture : les poids enregistrés sont repris dans le formulaire.
    Livewire::test('pages::programmes.ponderations')->call('ouvrir', $configuration->id)
        ->assertSet('poids.CONTROLE_CONTINU', '30.5')->assertSet('statut', 'verifie');
});

it('rejects invalid weights and keeps the stored configuration', function (array $poids, string $statut, string $champ): void {
    $this->actingAs(User::factory()->admin()->create());
    $configuration = ProgrammeMatiere::factory()->create();

    $test = Livewire::test('pages::programmes.ponderations')->call('ouvrir', $configuration->id)->set('statut', $statut);
    foreach ($poids as $code => $valeur) {
        $test->set("poids.{$code}", $valeur);
    }
    $test->call('enregistrer')->assertHasErrors($champ)->assertNotDispatched('programme-modifie');

    expect(poidsDe($configuration))->toBe([]);
})->with([
    'vérifiée sans total 100' => [['CONTROLE_CONTINU' => '30', 'EXAMEN_FINAL' => '60'], 'verifie', 'poids'],
    'total au-delà de 100' => [['CONTROLE_CONTINU' => '50', 'EXAMEN_FINAL' => '60'], 'incomplet', 'poids'],
    'poids négatif' => [['CONTROLE_CONTINU' => '-10'], 'incomplet', 'poids'],
    'trois décimales' => [['EXAMEN_FINAL' => '33.333'], 'incomplet', 'poids'],
    'aucune composante' => [[], 'absent', 'poids'],
    'statut inconnu' => [['EXAMEN_FINAL' => '100'], 'officiel', 'statut'],
]);

it('accepts a partial configuration when it is not verified', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $configuration = ProgrammeMatiere::factory()->create();

    Livewire::test('pages::programmes.ponderations')->call('ouvrir', $configuration->id)
        ->set('poids.CONTROLE_CONTINU', '40')->set('statut', 'incomplet')
        ->call('enregistrer')->assertHasNoErrors();

    expect(poidsDe($configuration))->toBe(['CONTROLE_CONTINU' => '40.00']);
});

it('refuses to change weights once grades reference the subject', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $configuration = ProgrammeMatiere::factory()->create();
    Note::factory()->pourProgrammeMatiere($configuration)->create();

    Livewire::test('pages::programmes.ponderations')->call('ouvrir', $configuration->id)
        ->assertSee('ne peuvent plus changer')
        ->set('poids.EXAMEN_FINAL', '100')->set('statut', 'verifie')
        ->call('enregistrer')->assertHasErrors('poids');

    expect(poidsDe($configuration))->toBe([]);
});

it('refuses weights on a frozen programme', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $configuration = ProgrammeMatiere::factory()->create();
    $configuration->unite->programme->forceFill(['statut' => 'en_revue'])->save();

    Livewire::test('pages::programmes.ponderations')->call('ouvrir', $configuration->id)
        ->set('poids.EXAMEN_FINAL', '100')->set('statut', 'verifie')
        ->call('enregistrer')->assertHasErrors('statut');

    expect(poidsDe($configuration))->toBe([]);
});

it('forbids weight editing to roles without programme management', function (Role $role): void {
    $this->actingAs(User::factory()->avecRoles($role)->create());
    $configuration = ProgrammeMatiere::factory()->create();

    Livewire::test('pages::programmes.ponderations')->call('ouvrir', $configuration->id)->assertForbidden();
})->with([Role::Scolarite, Role::Coordinateur, Role::Enseignant]);

it('shows the weights button only to programme managers', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $programme = $configuration->unite->programme;

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test('pages::programmes.show', ['programme' => $programme])->assertSee('Pondérations');

    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    $programme->coordinateurs()->attach($coordinateur->id);
    $this->actingAs($coordinateur);
    Livewire::test('pages::programmes.show', ['programme' => $programme])->assertOk()->assertDontSee('Pondérations');
});
