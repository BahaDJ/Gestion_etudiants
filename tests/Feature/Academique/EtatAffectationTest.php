<?php

use App\Enums\EtatAffectation;
use App\Models\AffectationEnseignant;
use App\Models\User;
use Illuminate\Support\Carbon;

it('computes the state of an assignment from its dates, bounds included', function (string $debut, ?string $fin, EtatAffectation $attendu): void {
    $affectation = AffectationEnseignant::factory()->make(['date_debut' => $debut, 'date_fin' => $fin]);

    expect($affectation->etat(Carbon::parse('2026-12-06')))->toBe($attendu);
})->with([
    'future, sans fin' => ['2027-01-01', null, EtatAffectation::AVenir],
    'future, avec fin' => ['2026-12-07', '2027-06-30', EtatAffectation::AVenir],
    'commence aujourd\'hui' => ['2026-12-06', null, EtatAffectation::EnCours],
    'en cours, sans fin' => ['2026-09-01', null, EtatAffectation::EnCours],
    'se termine aujourd\'hui' => ['2026-09-01', '2026-12-06', EtatAffectation::EnCours],
    'un seul jour, aujourd\'hui' => ['2026-12-06', '2026-12-06', EtatAffectation::EnCours],
    'terminée hier' => ['2026-09-01', '2026-12-05', EtatAffectation::Terminee],
]);

it('exposes the same state in the API while keeping the historical en_cours flag', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $future = AffectationEnseignant::factory()->create(['date_debut' => today()->addYear(), 'date_fin' => null]);

    $this->getJson(route('api.affectations.index', $future->programme_matiere_id))
        ->assertOk()
        ->assertJsonPath('data.0.etat', 'a_venir')
        ->assertJsonPath('data.0.en_cours', true);
});
