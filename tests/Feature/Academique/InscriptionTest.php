<?php

use App\Enums\StatutInscription;
use App\Enums\TypeNote;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\JournalAudit;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\EtudiantService;
use App\Services\InscriptionService;
use App\Services\NoteService;
use Illuminate\Validation\ValidationException;

function inscriptions(): InscriptionService
{
    return app(InscriptionService::class);
}

it('registers a student, freezes the class programme and records it in the audit log', function (): void {
    $programme = Programme::factory()->create();
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);
    $etudiant = Etudiant::factory()->create();

    $inscription = inscriptions()->inscrire($etudiant, ['classe_id' => $classe->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]);

    expect($inscription->statut)->toBe(StatutInscription::Active)
        ->and($inscription->programme_id)->toBe($programme->id)
        ->and($etudiant->refresh()->classe_id)->toBe($classe->id)
        ->and(JournalAudit::query()->where('action', 'inscription.creee')->where('cible_id', $inscription->id)->exists())->toBeTrue();
});

it('refuses a second active registration and an incoherent academic year', function (): void {
    $programme = Programme::factory()->create();
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);
    $etudiant = Etudiant::factory()->create();
    $autreAnnee = AnneeUniversitaire::factory()->create();

    expect(fn () => inscriptions()->inscrire($etudiant, ['classe_id' => $classe->id, 'annee_universitaire_id' => $autreAnnee->id]))
        ->toThrow(ValidationException::class);

    inscriptions()->inscrire($etudiant, ['classe_id' => $classe->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]);

    expect(fn () => inscriptions()->inscrire($etudiant, ['classe_id' => $classe->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]))
        ->toThrow(ValidationException::class);
});

it('enforces one active registration per student in the database', function (): void {
    $inscription = Inscription::factory()->create();

    expect(sqlState(fn () => Inscription::factory()->create(['etudiant_id' => $inscription->etudiant_id])))->toBe('23505')
        ->and(sqlState(fn () => Inscription::factory()->create(['statut' => StatutInscription::Terminee, 'date_fin' => null])))->toBe('23514')
        ->and(sqlState(fn () => Inscription::factory()->create(['date_debut' => '2030-01-02', 'date_fin' => '2030-01-01', 'statut' => StatutInscription::Terminee])))->toBe('23514');
});

it('keeps the history when a registered student changes class', function (): void {
    $annee = AnneeUniversitaire::factory()->create();
    [$a, $b] = Classe::factory()->count(2)->create();
    $etudiant = Etudiant::factory()->create(['classe_id' => $a->id]);
    $premiere = inscriptions()->inscrire($etudiant, ['classe_id' => $a->id, 'annee_universitaire_id' => $annee->id]);

    app(EtudiantService::class)->modifier($etudiant, ['classe_id' => $b->id, 'nom' => 'Nouveau']);

    $historique = $etudiant->refresh()->inscriptions()->get();

    expect($etudiant->classe_id)->toBe($b->id)
        ->and($etudiant->nom)->toBe('Nouveau')
        ->and($historique)->toHaveCount(2)
        ->and($premiere->refresh()->statut)->toBe(StatutInscription::Transferee)
        ->and($premiere->date_fin)->not->toBeNull()
        ->and($etudiant->inscriptionActive?->classe_id)->toBe($b->id)
        ->and($etudiant->inscriptionActive?->annee_universitaire_id)->toBe($annee->id);
});

it('still changes the class of a student without registration (legacy behaviour)', function (): void {
    $etudiant = Etudiant::factory()->create();
    $autre = Classe::factory()->create();

    app(EtudiantService::class)->modifier($etudiant, ['classe_id' => $autre->id]);

    expect($etudiant->refresh()->classe_id)->toBe($autre->id)->and(Inscription::query()->count())->toBe(0);
});

it('closes a registration and refuses to cancel one that carries grades', function (): void {
    $programme = Programme::factory()->create();
    $configuration = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => UniteEnseignement::factory()->create(['programme_id' => $programme->id])->id]);
    $classe = Classe::factory()->create(['programme_id' => $programme->id]);
    $etudiant = Etudiant::factory()->create(['classe_id' => $classe->id]);
    $inscription = inscriptions()->inscrire($etudiant, ['classe_id' => $classe->id, 'annee_universitaire_id' => $programme->annee_universitaire_id]);

    $note = app(NoteService::class)->enregistrer($etudiant, $configuration, 12, TypeNote::DS);

    expect($note->inscription_id)->toBe($inscription->id)
        ->and(fn () => inscriptions()->cloturer($inscription, StatutInscription::Annulee))->toThrow(ValidationException::class)
        ->and(inscriptions()->cloturer($inscription, StatutInscription::Terminee, 'Fin d\'année')->statut)->toBe(StatutInscription::Terminee)
        ->and(fn () => inscriptions()->cloturer($inscription->refresh(), StatutInscription::Terminee))->toThrow(ValidationException::class)
        ->and(fn () => inscriptions()->cloturer($inscription, StatutInscription::Active))->toThrow(ValidationException::class);
});

it('initialises registrations only for the year given, with a dry run', function (): void {
    $annee = AnneeUniversitaire::factory()->create(['libelle' => '2026-2027', 'date_debut' => '2026-09-01', 'date_fin' => '2027-08-31']);
    Etudiant::factory()->count(2)->create();
    Etudiant::factory()->create(['classe_id' => Classe::factory()->create(['actif' => false])->id]);

    $this->artisan('academic:inscriptions:initialiser', ['--annee' => '2026-2027', '--dry-run' => true])
        ->expectsOutputToContain('[simulation] Inscriptions créées : 2 ; ignorées : 1.')->assertSuccessful();
    expect(Inscription::query()->count())->toBe(0);

    $this->artisan('academic:inscriptions:initialiser', ['--annee' => '2026-2027'])->assertSuccessful();
    expect(Inscription::query()->where('annee_universitaire_id', $annee->id)->count())->toBe(2);

    $this->artisan('academic:inscriptions:initialiser', ['--annee' => '1999-2000'])->assertFailed();
});

it('exposes registrations through the API to administrators only', function (): void {
    $annee = AnneeUniversitaire::factory()->create();
    $classe = Classe::factory()->create();
    $etudiant = Etudiant::factory()->create();

    $this->actingAs(User::factory()->enseignant()->create())
        ->postJson(route('api.etudiants.inscriptions.store', $etudiant), ['classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id])
        ->assertForbidden();

    $this->actingAs(User::factory()->admin()->create());

    $this->postJson(route('api.etudiants.inscriptions.store', $etudiant), ['classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id, 'programme_id' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors(['programme_id']);

    $id = $this->postJson(route('api.etudiants.inscriptions.store', $etudiant), ['classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id])
        ->assertCreated()->assertJsonPath('data.statut', 'active')->assertJsonPath('data.classe.id', $classe->id)->json('data.id');

    $this->getJson(route('api.etudiants.inscriptions.index', $etudiant))->assertOk()->assertJsonCount(1, 'data');
    $this->postJson(route('api.inscriptions.cloturer', $id), ['statut' => 'active'])->assertUnprocessable();
    $this->postJson(route('api.inscriptions.cloturer', $id), ['statut' => 'terminee'])->assertOk()->assertJsonPath('data.statut', 'terminee');
});
