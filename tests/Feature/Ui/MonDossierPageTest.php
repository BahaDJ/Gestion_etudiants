<?php

use App\Enums\StatutInscription;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Models\User;
use App\Services\CompteEtudiantService;

/**
 * @return array{0: User, 1: Etudiant}
 */
function etudiantConnecte(?Programme $programme = null): array
{
    $compte = User::factory()->etudiant()->create();
    $etudiant = Etudiant::factory()->create();
    app(CompteEtudiantService::class)->lier($etudiant, $compte);
    Inscription::factory()->create(['etudiant_id' => $etudiant->id, 'classe_id' => $etudiant->classe_id, 'programme_id' => $programme?->id]);

    return [$compte, $etudiant];
}

it('shows a linked student their own registration and validated programme', function (): void {
    $programme = Programme::factory()->create();
    $unite = UniteEnseignement::factory()->create(['programme_id' => $programme->id, 'code' => 'UE-MON', 'credits' => 6]);
    $ecue = ProgrammeMatiere::factory()->create(['unite_enseignement_id' => $unite->id]);
    $enseignant = Enseignant::factory()->create(['prenom' => 'Leila', 'nom' => 'Trabelsi']);
    AffectationEnseignant::factory()->create(['programme_matiere_id' => $ecue->id, 'enseignant_id' => $enseignant->id, 'date_debut' => today()->subMonth(), 'date_fin' => null]);
    [$compte, $etudiant] = etudiantConnecte($programme);

    $this->actingAs($compte)->get(route('mon-dossier'))
        ->assertOk()
        ->assertSee($etudiant->nom)
        ->assertSee('UE-MON')
        ->assertSee($ecue->matiere->intitule)
        ->assertSee('Leila Trabelsi')
        ->assertSee(StatutInscription::Active->libelle());
});

it('never shows another student, nor a programme that is not validated', function (): void {
    $brouillon = Programme::factory()->brouillon()->create();
    UniteEnseignement::factory()->create(['programme_id' => $brouillon->id, 'code' => 'UE-BROUILLON']);
    [$compte] = etudiantConnecte($brouillon);
    $autre = Etudiant::factory()->create(['nom' => 'Autreetudiant']);

    $this->actingAs($compte)->get(route('mon-dossier'))
        ->assertOk()
        ->assertSee('en cours de validation')
        ->assertDontSee('UE-BROUILLON')
        ->assertDontSee('Autreetudiant');
});

it('explains the missing link to an unlinked student', function (): void {
    $this->actingAs(User::factory()->etudiant()->create())->get(route('mon-dossier'))
        ->assertOk()->assertSee('Aucune fiche étudiant liée');
});

it('keeps students out of the administration and refuses the student area to other roles', function (): void {
    [$compte, $etudiant] = etudiantConnecte();
    $this->actingAs($compte);

    $this->get(route('etudiants.show', $etudiant))->assertForbidden();
    $this->getJson(route('api.etudiants.show', $etudiant))->assertForbidden();
    $this->getJson(route('api.etudiants.notes', $etudiant))->assertForbidden();
    $this->get(route('mes-affectations'))->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())->get(route('mon-dossier'))->assertForbidden();
    $this->actingAs(User::factory()->enseignant()->create())->get(route('mon-dossier'))->assertForbidden();
});

it('loses access when the account is deactivated', function (): void {
    [$compte] = etudiantConnecte();
    $compte->forceFill(['actif' => false])->save();

    $this->actingAs($compte)->get(route('mon-dossier'))->assertRedirect();
    $this->assertGuest();
});
