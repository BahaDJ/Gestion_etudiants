<?php

use App\Enums\Niveau;
use App\Enums\StatutProgramme;
use App\Models\AffectationEnseignant;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\Specialite;
use App\Models\UniteEnseignement;

it('navigates from a program down to its subjects and back up', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $unite = $configuration->unite;
    $programme = $unite->programme;

    expect($programme->unites->pluck('id')->all())->toBe([$unite->id])
        ->and($unite->matieres->pluck('id')->all())->toBe([$configuration->id])
        ->and($configuration->matiere)->toBeInstanceOf(Matiere::class)
        ->and($configuration->unite->programme->is($programme))->toBeTrue()
        ->and($programme->specialite)->toBeInstanceOf(Specialite::class)
        ->and($programme->anneeUniversitaire)->toBeInstanceOf(AnneeUniversitaire::class)
        ->and($programme->niveau)->toBe(Niveau::L1)
        ->and($programme->statut)->toBe(StatutProgramme::Valide);
});

it('reuses one subject in several programs with different coefficients and hours', function (): void {
    $matiere = Matiere::factory()->sansDonneesHistoriques()->create(['intitule' => 'Algèbre']);
    $l1 = UniteEnseignement::factory()->create();
    $l2 = UniteEnseignement::factory()->create([
        'programme_id' => Programme::factory()->niveau(Niveau::L2), 'semestre' => 3,
    ]);

    ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $l1->id, 'matiere_id' => $matiere->id, 'coefficient' => 1.5, 'heures_cours' => 21]);
    ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $l2->id, 'matiere_id' => $matiere->id, 'coefficient' => 2, 'heures_cours' => 31.5]);

    $configurations = $matiere->programmeMatieres()->orderBy('id')->get();

    expect($configurations)->toHaveCount(2)
        ->and($configurations->pluck('coefficient')->all())->toBe(['1.50', '2.00'])
        ->and($configurations->pluck('heures_cours')->all())->toBe(['21.00', '31.50'])
        ->and(Matiere::query()->where('intitule', 'Algèbre')->count())->toBe(1);
});

it('keeps different teachers for the same subject in different academic years', function (): void {
    $matiere = Matiere::factory()->sansDonneesHistoriques()->create();
    $enseignantA = Enseignant::factory()->create();
    $enseignantB = Enseignant::factory()->create();

    $anneeA = ProgrammeMatiere::factory()->create(['matiere_id' => $matiere->id]);
    $anneeB = ProgrammeMatiere::factory()->create(['matiere_id' => $matiere->id]);

    AffectationEnseignant::factory()->create(['programme_matiere_id' => $anneeA->id, 'enseignant_id' => $enseignantA->id]);
    AffectationEnseignant::factory()->create(['programme_matiere_id' => $anneeB->id, 'enseignant_id' => $enseignantB->id]);

    expect($anneeA->affectations->first()->enseignant->is($enseignantA))->toBeTrue()
        ->and($anneeB->affectations->first()->enseignant->is($enseignantB))->toBeTrue()
        ->and($enseignantA->affectations)->toHaveCount(1)
        ->and($matiere->fresh()->enseignant_id)->toBeNull();
});

it('links a grade to the exact subject configuration', function (): void {
    $configuration = ProgrammeMatiere::factory()->create();
    $note = Note::factory()->pourProgrammeMatiere($configuration)->create();

    expect($note->programmeMatiere->is($configuration))->toBeTrue()
        ->and($note->matiere_id)->toBe($configuration->matiere_id)
        ->and($configuration->notes)->toHaveCount(1);
});

it('keeps legacy grades without academic context', function (): void {
    $note = Note::factory()->create();

    expect($note->programme_matiere_id)->toBeNull()->and($note->programmeMatiere)->toBeNull();
});

it('attaches a class to a program and a student keeps his class', function (): void {
    $programme = Programme::factory()->create();
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);
    $etudiant = Etudiant::factory()->create(['classe_id' => $classe->id]);

    expect($classe->programme->is($programme))->toBeTrue()
        ->and($programme->classes->pluck('id')->all())->toBe([$classe->id])
        ->and($etudiant->classe->programme->is($programme))->toBeTrue()
        ->and(Classe::factory()->create()->programme_id)->toBeNull();
});

it('defaults a new program to draft status', function (): void {
    $programme = Programme::query()->create(['niveau' => Niveau::L2]);

    expect($programme->fresh()->statut)->toBe(StatutProgramme::Brouillon)
        ->and($programme->estValide())->toBeFalse()
        ->and(Programme::query()->valides()->count())->toBe(0);
});

it('defaults a new configuration to unknown assessment', function (): void {
    $configuration = ProgrammeMatiere::factory()->create()->fresh();

    expect($configuration->evaluation_statut->value)->toBe('absent')
        ->and($configuration->regles)->toHaveCount(0);
});
