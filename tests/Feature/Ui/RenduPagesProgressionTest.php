<?php

use App\Enums\Role;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\FeuilleNotes;
use App\Models\Programme;
use App\Models\User;
use App\Services\CompteEnseignantService;
use App\Services\RoleService;
use App\Services\SessionControleService;
use Livewire\Livewire;

/**
 * Rendu HTTP complet (layout, navigation, composants Flux) des pages nouvelles ou modifiées, avec des données
 * réalistes, pour chaque rôle concerné. Substitut partiel à une vérification dans un navigateur : il ne détecte ni
 * erreur JavaScript, ni défaut visuel, ni problème de mise en page mobile ou sombre.
 */
it('renders every new or modified page for the roles that use it, with only the actions they may perform', function (): void {
    $s = cycleControle();
    $p = $s['programme'];
    $admin = $s['admin'];
    app(SessionControleService::class)->avancer($s['session']);
    app(SessionControleService::class)->inscrire($s['session']->fresh(), $s['etudiant'], $s['C'], true, 'Inscription par la scolarité');
    app(SessionControleService::class)->avancer($s['session']->fresh());
    publierControle($s['session'], $s['C'], [$s['etudiant']->id => ['statut' => 'note', 'valeur' => '13']]);
    $feuille = FeuilleNotes::query()->whereNotNull('session_controle_id')->sole();

    $scolarite = User::factory()->avecRoles(Role::Scolarite)->create();
    $coordinateur = User::factory()->avecRoles(Role::Coordinateur)->create();
    app(RoleService::class)->coordonner($coordinateur, $p);
    $etudiant = User::factory()->avecRoles(Role::Etudiant)->create();
    $s['etudiant']->forceFill(['user_id' => $etudiant->id])->save();
    $enseignant = User::factory()->enseignant()->create();
    $fiche = Enseignant::factory()->create();
    app(CompteEnseignantService::class)->lier($fiche, $enseignant);
    AffectationEnseignant::factory()->create(['programme_matiere_id' => $s['C']->id, 'enseignant_id' => $fiche->id, 'date_debut' => today()->subMonth(), 'date_fin' => null]);

    // Administration académique : toutes les actions de configuration.
    $this->actingAs($admin)->get(route('programmes.show', $p))->assertOk()->assertSee(route('programmes.controle', $p))->assertSee(route('programmes.options', $p))->assertSee(route('programmes.progression', $p));
    $this->actingAs($admin)->get(route('programmes.controle', $p))->assertOk()->assertSee('Nouvelle session')->assertSee('Passer à')->assertSee('Inscrit(e)');
    $this->actingAs($admin)->get(route('programmes.options', $p))->assertOk()->assertSee('Nouveau groupe');
    $this->actingAs($admin)->get(route('programmes.progression', $p))->assertOk()->assertSee('Crédits obtenus / tentés');
    $this->actingAs($admin)->get(route('programmes.resultats', $p))->assertOk()->assertSee('Contrôle (rattrapage)');
    $this->actingAs($admin)->get(route('regles-academiques.index'))->assertOk();
    $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('Circuits académiques')->assertSee('Sessions de contrôle en cours');

    // Résultats de contrôle : sélecteur de session.
    Livewire::actingAs($admin)->test('pages::programmes.resultats', ['programme' => $p])->set('session', 'controle')->assertOk()->assertSee('Non figé');

    // Scolarité : inscriptions, sans configuration ni cycle de session.
    $this->actingAs($scolarite)->get(route('programmes.controle', $p))->assertOk()->assertDontSee('Nouvelle session')->assertDontSee('Passer à');
    $this->actingAs($scolarite)->get(route('programmes.options', $p))->assertOk()->assertDontSee('Nouveau groupe');
    $this->actingAs($scolarite)->get(route('dashboard'))->assertOk()->assertSee('Circuits académiques');

    // Coordinateur : consultation seule.
    $this->actingAs($coordinateur)->get(route('programmes.controle', $p))->assertOk()->assertDontSee('Nouvelle session')->assertDontSee('Passer à')->assertDontSee('wire:click="ouvrirInscription', false);
    $this->actingAs($coordinateur)->get(route('programmes.progression', $p))->assertOk()->assertDontSee('wire:submit="confirmer"', false);
    $this->actingAs($coordinateur)->get(route('dashboard'))->assertOk()->assertDontSee('Circuits académiques');

    // Enseignant : feuille de contrôle de sa matière, sans accès aux pages de programme.
    $this->actingAs($enseignant)->get(route('feuilles.index'))->assertOk();
    $this->actingAs($enseignant)->get(route('feuilles.show', $feuille))->assertOk();
    $this->actingAs($enseignant)->get(route('programmes.controle', $p))->assertForbidden();

    // Étudiant : ses notes (note de contrôle signalée), son parcours, rien d'autre.
    $this->actingAs($etudiant)->get(route('mes-notes'))->assertOk()->assertSee('Contrôle');
    $this->actingAs($etudiant)->get(route('mon-parcours'))->assertOk()->assertSee('Crédits obtenus')->assertSee(route('mon-parcours'));
    $this->actingAs($etudiant)->get(route('programmes.progression', $p))->assertForbidden();
});

it('renders understandable empty states', function (): void {
    $p = Programme::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('programmes.controle', $p))->assertOk()->assertSee('Aucune session de contrôle');
    $this->actingAs($admin)->get(route('programmes.options', $p))->assertOk()->assertSee('Aucun groupe d');
    $this->actingAs($admin)->get(route('programmes.progression', $p))->assertOk()->assertSee('Aucun étudiant');
    // Étudiant sans fiche liée.
    $this->actingAs(User::factory()->avecRoles(Role::Etudiant)->create())->get(route('mon-parcours'))->assertOk()->assertSee('Aucun parcours');
});
