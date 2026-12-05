<?php

use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

function programmeAvecMatiereUi(): ProgrammeMatiere
{
    $programme = Programme::factory()->create();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'code' => 'UE-TEST']);

    return ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id]);
}

it('lists programmes and filters by level', function (): void {
    Programme::factory()->create(['niveau' => 'L1']);
    Programme::factory()->create(['niveau' => 'L3']);

    Livewire::test('pages::programmes.index')
        ->assertSee('sur 2 résultats')
        ->set('filtreNiveau', 'L3')->assertSee('sur 1 résultats');
});

it('shows the structure of a programme', function (): void {
    $configuration = programmeAvecMatiereUi();

    Livewire::test('pages::programmes.show', ['programme' => $configuration->unite->programme])
        ->assertSee('UE-TEST')
        ->assertSee($configuration->matiere->intitule)
        ->assertSee('Non affecté');
});

it('assigns a teacher to a programme subject', function (): void {
    $configuration = programmeAvecMatiereUi();
    $enseignant = Enseignant::factory()->create();

    Livewire::test('pages::programmes.affectations')
        ->call('ouvrir', $configuration->id)
        ->set('enseignant_id', (string) $enseignant->id)
        ->set('date_debut', '2026-09-01')
        ->call('affecter')
        ->assertHasNoErrors()
        ->assertDispatched('affectation-modifiee');

    expect(AffectationEnseignant::query()->where('programme_matiere_id', $configuration->id)->count())->toBe(1);
});

it('validates the assignment form', function (): void {
    $configuration = programmeAvecMatiereUi();

    Livewire::test('pages::programmes.affectations')
        ->call('ouvrir', $configuration->id)
        ->set('date_debut', '')
        ->call('affecter')
        ->assertHasErrors(['enseignant_id', 'date_debut'])
        ->set('enseignant_id', (string) Enseignant::factory()->create()->id)
        ->set('date_debut', '2026-09-10')->set('date_fin', '2026-09-01')
        ->call('affecter')
        ->assertHasErrors(['date_fin']);
});

it('replaces a teacher and keeps the history', function (): void {
    $configuration = programmeAvecMatiereUi();
    [$ancien, $nouveau] = [Enseignant::factory()->create(), Enseignant::factory()->create()];
    $actuelle = AffectationEnseignant::factory()->create([
        'programme_matiere_id' => $configuration->id,
        'enseignant_id' => $ancien->id,
        'date_debut' => now()->subMonth()->toDateString(),
        'date_fin' => null,
    ]);

    Livewire::test('pages::programmes.affectations')
        ->call('ouvrir', $configuration->id)
        ->call('preparerRemplacement', $actuelle->id)
        ->set('nouvel_enseignant_id', (string) $nouveau->id)
        ->set('date_effet', now()->toDateString())
        ->call('remplacer')
        ->assertHasNoErrors()
        ->assertDispatched('affectation-modifiee');

    expect(AffectationEnseignant::query()->where('programme_matiere_id', $configuration->id)->count())->toBe(2)
        ->and($actuelle->fresh()->date_fin)->not->toBeNull();
});

it('refuses to replace a teacher by the same teacher', function (): void {
    $configuration = programmeAvecMatiereUi();
    $enseignant = Enseignant::factory()->create();
    $actuelle = AffectationEnseignant::factory()->create([
        'programme_matiere_id' => $configuration->id,
        'enseignant_id' => $enseignant->id,
        'date_debut' => now()->subMonth()->toDateString(),
        'date_fin' => null,
    ]);

    Livewire::test('pages::programmes.affectations')
        ->call('ouvrir', $configuration->id)
        ->call('preparerRemplacement', $actuelle->id)
        ->set('nouvel_enseignant_id', (string) $enseignant->id)
        ->set('date_effet', now()->toDateString())
        ->call('remplacer')
        ->assertHasErrors(['nouvel_enseignant_id']);
});
