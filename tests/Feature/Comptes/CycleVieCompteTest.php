<?php

use App\Enums\Role;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\InvitationCompte;
use App\Models\JournalAudit;
use App\Models\User;
use App\Notifications\InvitationCompteNotification;
use App\Services\EtudiantService;
use App\Services\InvitationCompteService;
use App\Services\ProvisionnementCompteService;
use App\Services\ReconciliationComptesService;
use App\Services\UtilisateurService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Cycle de vie des comptes : provisionnement automatique depuis les fiches, invitation d'activation (distincte de la
 * réinitialisation), révocation, renvoi, régularisation des comptes existants et garde-fous de sécurité.
 */
function jetonEnvoye(User $user): string
{
    $jeton = null;
    Notification::assertSentTo($user, InvitationCompteNotification::class, function (InvitationCompteNotification $n) use (&$jeton): bool {
        $jeton = basename(parse_url($n->lien(), PHP_URL_PATH));

        return true;
    });

    return (string) $jeton;
}

function creerEtudiantParLaScolarite(string $email = 'sami.benali@univ.tn'): Etudiant
{
    test()->actingAs(User::factory()->avecRoles(Role::Scolarite)->create());

    Livewire::test('pages::etudiants.index')
        ->set('nom', 'Ben Ali')->set('prenom', 'Sami')->set('email', $email)->set('classe_id', (string) Classe::factory()->create()->id)
        ->call('enregistrer')->assertHasNoErrors();

    return Etudiant::query()->with('user')->where('email', mb_strtolower($email))->firstOrFail();
}

// ------------------------------------------------------------------ Provisionnement automatique

it('provisions the student account, role, link and invitation in the student creation workflow', function (): void {
    Notification::fake();
    $etudiant = creerEtudiantParLaScolarite();
    $user = $etudiant->user;

    expect($user)->not->toBeNull()
        ->and($user->email)->toBe('sami.benali@univ.tn')
        ->and($user->name)->toBe('Sami Ben Ali')
        ->and($user->roles())->toBe([Role::Etudiant])
        ->and($user->active_le)->toBeNull()
        ->and($user->derniereInvitation->statut())->toBe(InvitationCompte::EN_ATTENTE)
        ->and($user->derniereInvitation->envoyee_le)->not->toBeNull()
        ->and(JournalAudit::query()->where('action', 'compte.provisionne')->where('cible_id', $etudiant->id)->exists())->toBeTrue();
    Notification::assertSentTo($user, InvitationCompteNotification::class);
    Notification::assertNotSentTo($user, ResetPassword::class);
});

it('provisions the teacher account from the teacher creation workflow', function (): void {
    Notification::fake();
    $this->actingAs(User::factory()->avecRoles(Role::AdminAcademique)->create());

    Livewire::test('pages::enseignants.index')->set('nom', 'Trabelsi')->set('prenom', 'Amel')->set('email', 'Amel.T@Univ.TN')->call('creer')->assertHasNoErrors();

    $enseignant = Enseignant::query()->with('user')->where('email', 'amel.t@univ.tn')->firstOrFail();
    expect($enseignant->user->roles())->toBe([Role::Enseignant])->and($enseignant->user->email)->toBe('amel.t@univ.tn');
    Notification::assertSentTo($enseignant->user, InvitationCompteNotification::class);
});

it('never links or merges an existing account that already uses the e-mail (D09), and reports the conflict', function (): void {
    Notification::fake();
    $existant = User::factory()->create(['email' => 'sami.benali@univ.tn']);
    $avant = User::query()->count();

    $etudiant = creerEtudiantParLaScolarite('Sami.BenAli@Univ.TN');

    expect($etudiant->user_id)->toBeNull()
        ->and(User::query()->count())->toBe($avant + 1) // le seul compte créé est celui de la scolarité (acteur)
        ->and($existant->fresh()->roles())->toBe([])
        ->and(JournalAudit::query()->where('action', 'compte.conflit_email')->where('cible_id', $etudiant->id)->exists())->toBeTrue();
    Notification::assertNothingSentTo($existant);
    $this->get(route('etudiants.show', $etudiant))->assertSee('Adresse déjà utilisée par un compte');
});

it('rolls back the student record when provisioning fails', function (): void {
    $this->mock(InvitationCompteService::class, fn ($m) => $m->shouldReceive('inviter')->andThrow(new RuntimeException('panne')));
    $avant = [Etudiant::query()->count(), User::query()->count()];

    expect(fn () => app(EtudiantService::class)->creer(['nom' => 'X', 'prenom' => 'Y', 'email' => 'xy@univ.tn', 'classe_id' => Classe::factory()->create()->id]))
        ->toThrow(RuntimeException::class);
    expect([Etudiant::query()->count(), User::query()->count()])->toBe($avant);
});

it('never provisions twice for the same record', function (): void {
    Notification::fake();
    $etudiant = creerEtudiantParLaScolarite();
    $comptes = User::query()->count();

    expect(app(ProvisionnementCompteService::class)->etudiant($etudiant))->toBe(ProvisionnementCompteService::DEJA_LIE)
        ->and(User::query()->count())->toBe($comptes);
});

it('records a real mail transport failure, keeps the account, and lets the invitation be resent', function (): void {
    config(['mail.mailers.panne' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2], 'mail.default' => 'panne']);
    $etudiant = creerEtudiantParLaScolarite();
    $invitation = $etudiant->user->derniereInvitation;

    expect($invitation->envoyee_le)->toBeNull()
        ->and($invitation->echec_envoi_le)->not->toBeNull()
        ->and($invitation->statut())->toBe(InvitationCompte::ECHEC_ENVOI)
        ->and(JournalAudit::query()->where('action', 'compte.invitation_echec')->exists())->toBeTrue();

    Notification::fake();
    Livewire::test('pages::etudiants.compte', ['etudiant' => $etudiant])->call('renvoyerInvitation')->assertHasNoErrors();
    expect($invitation->fresh()->statut())->toBe(InvitationCompte::REVOQUEE)
        ->and($etudiant->user->fresh()->derniereInvitation->envoyee_le)->not->toBeNull();
});

// ------------------------------------------------------------------ Invitation et activation

it('sends a single-use link on the configured URL, stores only a hash, and never sends a password', function (): void {
    Notification::fake();
    config(['app.url' => 'https://scolarite.exemple.tn']);
    $user = creerEtudiantParLaScolarite()->user;
    $jeton = jetonEnvoye($user);

    Notification::assertSentTo($user, InvitationCompteNotification::class, function (InvitationCompteNotification $n) use ($user): bool {
        $mail = $n->toMail($user);
        $texte = implode(' ', [...$mail->introLines, ...$mail->outroLines]);

        return str_starts_with($n->lien(), 'https://scolarite.exemple.tn/activation/')
            && str_contains($texte, 'Aucun mot de passe ne vous est envoyé') && ! str_contains($texte, 'mot de passe :');
    });
    expect($jeton)->toMatch('/^[0-9a-f]{64}$/')
        ->and(InvitationCompte::query()->where('jeton_hash', $jeton)->exists())->toBeFalse()
        ->and(InvitationCompte::query()->where('jeton_hash', hash('sha256', $jeton))->exists())->toBeTrue();
});

it('activates the account with a password chosen by its holder, without logging in', function (): void {
    Notification::fake();
    $user = creerEtudiantParLaScolarite()->user;
    $jeton = jetonEnvoye($user);
    auth()->logout();

    $this->get(route('activation.show', $jeton))->assertOk()->assertSee('Sami Ben Ali')->assertSee('sami.benali@univ.tn');
    $this->post(route('activation.store', $jeton), ['password' => 'Nouveau-mot-2026!', 'password_confirmation' => 'Nouveau-mot-2026!'])
        ->assertRedirect(route('login'))->assertSessionHas('status');

    $user->refresh();
    expect(Hash::check('Nouveau-mot-2026!', $user->password))->toBeTrue()
        ->and($user->active_le)->not->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->derniereInvitation->statut())->toBe(InvitationCompte::ACCEPTEE)
        ->and(JournalAudit::query()->where('action', 'compte.active')->where('cible_id', $user->id)->exists())->toBeTrue();
    $this->assertGuest();

    // Usage unique : le même lien ne sert plus, et ne révèle rien.
    $this->get(route('activation.show', $jeton))->assertSee('invalide, expiré ou déjà utilisé')->assertDontSee('sami.benali@univ.tn');
    $this->post(route('activation.store', $jeton), ['password' => 'Autre-mot-2026!', 'password_confirmation' => 'Autre-mot-2026!'])->assertSessionHasErrors('jeton');
    expect(Hash::check('Nouveau-mot-2026!', $user->fresh()->password))->toBeTrue();

    // Le titulaire se connecte ensuite avec le rôle étudiant.
    $this->post(route('login.store'), ['email' => 'sami.benali@univ.tn', 'password' => 'Nouveau-mot-2026!'])->assertRedirect();
    $this->assertAuthenticatedAs($user);
    $this->get(route('mon-dossier'))->assertOk();
    expect($user->fresh()->derniere_connexion_le)->not->toBeNull();
});

it('rejects wrong, malformed, expired and revoked tokens with the same response', function (): void {
    Notification::fake();
    $user = creerEtudiantParLaScolarite()->user;
    $jeton = jetonEnvoye($user);
    auth()->logout();

    foreach ([str_repeat('a', 64), 'abc', strtoupper($jeton)] as $faux) {
        $this->get(route('activation.show', $faux))->assertSee('invalide, expiré ou déjà utilisé');
    }

    $this->travel(8)->days();
    $this->get(route('activation.show', $jeton))->assertSee('invalide, expiré ou déjà utilisé');
    $this->post(route('activation.store', $jeton), ['password' => 'Mot-2026-long!', 'password_confirmation' => 'Mot-2026-long!'])->assertSessionHasErrors('jeton');
    $this->travelBack();

    app(InvitationCompteService::class)->revoquer($user, 'test');
    $this->get(route('activation.show', $jeton))->assertSee('invalide, expiré ou déjà utilisé');
    expect($user->fresh()->active_le)->toBeNull();
});

it('invalidates the previous token when an invitation is resent, and allows a single pending one', function (): void {
    Notification::fake();
    $user = creerEtudiantParLaScolarite()->user;
    $ancien = jetonEnvoye($user);
    Notification::fake();

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test('pages::utilisateurs.show', ['utilisateur' => User::factory()->make()->forceFill(['id' => $user->id])])->assertOk();
    app(InvitationCompteService::class)->inviter($user);
    $nouveau = jetonEnvoye($user);

    expect(app(InvitationCompteService::class)->valide($ancien))->toBeNull()
        ->and(app(InvitationCompteService::class)->valide($nouveau)?->user_id)->toBe($user->id)
        ->and(InvitationCompte::query()->where('user_id', $user->id)->whereNull('revoquee_le')->whereNull('acceptee_le')->count())->toBe(1)
        ->and(sqlState(fn () => InvitationCompte::query()->forceCreate(['user_id' => $user->id, 'jeton_hash' => str_repeat('b', 64), 'expire_le' => now()->addDay()])))->toBe('23505');
});

it('validates the password and binds the token to its own account only', function (): void {
    Notification::fake();
    $a = creerEtudiantParLaScolarite('a@univ.tn')->user;
    $b = creerEtudiantParLaScolarite('b@univ.tn')->user;
    $jetonA = jetonEnvoye($a);
    auth()->logout();

    $this->post(route('activation.store', $jetonA), ['password' => 'Mot-2026-long!', 'password_confirmation' => 'different'])->assertSessionHasErrors('password');
    expect($a->fresh()->active_le)->toBeNull();

    $this->post(route('activation.store', $jetonA), ['password' => 'Mot-2026-long!', 'password_confirmation' => 'Mot-2026-long!', 'user_id' => $b->id, 'email' => $b->email]);
    expect($a->fresh()->active_le)->not->toBeNull()->and($b->fresh()->active_le)->toBeNull()
        ->and(Hash::check('Mot-2026-long!', $b->fresh()->password))->toBeFalse();
});

it('rate-limits the public activation endpoint and refuses logged-in users', function (): void {
    foreach (range(1, 10) as $i) {
        $this->get(route('activation.show', str_repeat('c', 64)))->assertOk();
    }
    $this->get(route('activation.show', str_repeat('c', 64)))->assertTooManyRequests();

    $this->travel(2)->minutes();
    $this->actingAs(User::factory()->create());
    $this->get(route('activation.show', str_repeat('d', 64)))->assertRedirect();
});

// ------------------------------------------------------------------ Réinitialisation séparée, états du compte

it('keeps password reset separate: resetting activates a pending account without touching the record', function (): void {
    Notification::fake();
    $etudiant = creerEtudiantParLaScolarite();
    $user = $etudiant->user;
    auth()->logout();

    $this->post(route('password.email'), ['email' => $user->email]);
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user): bool {
        $this->post(route('password.update'), ['token' => $n->token, 'email' => $user->email, 'password' => 'Reset-2026-long!', 'password_confirmation' => 'Reset-2026-long!'])->assertSessionHasNoErrors();

        return true;
    });

    expect($user->fresh()->active_le)->not->toBeNull()
        ->and($user->fresh()->derniereInvitation->statut())->toBe(InvitationCompte::REVOQUEE)
        ->and($etudiant->fresh()->only(['nom', 'prenom', 'email', 'classe_id', 'user_id']))->toBe($etudiant->only(['nom', 'prenom', 'email', 'classe_id', 'user_id']))
        ->and(Password::broker()->getRepository()->recentlyCreatedToken($user))->toBeFalse();
});

it('revokes the pending invitation when the account is disabled or its e-mail changes; a disabled account cannot log in', function (): void {
    Notification::fake();
    $user = creerEtudiantParLaScolarite()->user;
    $jeton = jetonEnvoye($user);
    $this->actingAs(User::factory()->admin()->create());

    app(UtilisateurService::class)->changerStatut($user, false);
    expect(app(InvitationCompteService::class)->valide($jeton))->toBeNull();
    expect(fn () => app(InvitationCompteService::class)->inviter($user->fresh()))->toThrow(ValidationException::class, 'désactivé');

    app(UtilisateurService::class)->changerStatut($user->fresh(), true);
    app(InvitationCompteService::class)->inviter($user->fresh());
    app(UtilisateurService::class)->modifier($user->fresh(), ['name' => $user->name, 'email' => 'nouvelle@univ.tn']);
    expect($user->fresh()->derniereInvitation->statut())->toBe(InvitationCompte::REVOQUEE);

    $user->fresh()->forceFill(['password' => 'Connu-2026-long!', 'actif' => false])->save();
    auth()->logout();
    $this->post(route('login.store'), ['email' => 'nouvelle@univ.tn', 'password' => 'Connu-2026-long!'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('refuses self-deletion of an account linked to an academic record, and keeps the record on deletion of the record', function (): void {
    Notification::fake();
    $etudiant = creerEtudiantParLaScolarite();
    $user = $etudiant->user;
    $user->forceFill(['password' => 'Connu-2026-long!', 'active_le' => now(), 'email_verified_at' => now()])->save();
    $this->actingAs($user);

    Livewire::test('pages::settings.delete-user-modal')->set('password', 'Connu-2026-long!')->call('deleteUser')->assertHasErrors('password');
    expect($user->fresh())->not->toBeNull()->and($etudiant->fresh()->user_id)->toBe($user->id);

    // Supprimer une fiche sans note conserve le compte (jamais supprimé) et révoque une invitation en attente.
    $autre = creerEtudiantParLaScolarite('autre@univ.tn');
    app(EtudiantService::class)->supprimer($autre);
    expect(User::query()->whereKey($autre->user_id)->exists())->toBeTrue()
        ->and(User::query()->find($autre->user_id)->derniereInvitation->statut())->toBe(InvitationCompte::REVOQUEE);
});

// ------------------------------------------------------------------ Autorisations

it('restricts provisioning and invitation actions to the right permissions (no IDOR through the record)', function (): void {
    Notification::fake();
    $etudiant = creerEtudiantParLaScolarite();
    $scolarite = auth()->user();

    // La scolarité renvoie l'invitation du compte de SA fiche, mais n'a aucune action de sécurité sur les comptes.
    Livewire::test('pages::etudiants.compte', ['etudiant' => $etudiant])->call('renvoyerInvitation')->assertHasNoErrors();
    $this->get(route('utilisateurs.show', $etudiant->user))->assertForbidden();

    // Un gestionnaire des enseignants (structure.gerer sans etudiants.gerer) ne provisionne pas un étudiant.
    $sans = Etudiant::factory()->create();
    $this->actingAs(User::factory()->avecRoles(Role::Coordinateur)->create());
    Livewire::test('pages::utilisateurs.regularisation')->assertForbidden();

    // Un étudiant ou un enseignant ne crée aucune fiche, donc aucun compte.
    foreach ([Role::Etudiant, Role::Enseignant] as $role) {
        $this->actingAs(User::factory()->avecRoles($role)->create());
        $avant = User::query()->count();
        $this->postJson(route('api.etudiants.store'), ['nom' => 'A', 'prenom' => 'B', 'email' => 'ab@univ.tn', 'classe_id' => $etudiant->classe_id])->assertForbidden();
        expect(User::query()->count())->toBe($avant);
    }

    // Un administrateur académique (sans utilisateurs.gerer) ne renvoie pas l'invitation d'un compte depuis Utilisateurs.
    $this->actingAs(User::factory()->avecRoles(Role::AdminAcademique)->create());
    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $etudiant->user])->call('renvoyerInvitation')->assertForbidden();
    Livewire::test('pages::etudiants.compte', ['etudiant' => $sans])->call('provisionner')->assertHasNoErrors();
    expect($sans->fresh()->user_id)->not->toBeNull()->and($scolarite->id)->not->toBe($sans->fresh()->user_id);
});

it('lets a super administrator resend and revoke an invitation from the account page', function (): void {
    Notification::fake();
    $user = creerEtudiantParLaScolarite()->user;
    $this->actingAs(User::factory()->avecRoles(Role::SuperAdmin)->create());

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $user])->assertSee('Invitation envoyée')
        ->call('revoquerInvitation')->assertHasNoErrors();
    expect($user->fresh()->derniereInvitation->statut())->toBe(InvitationCompte::REVOQUEE);

    Livewire::test('pages::utilisateurs.show', ['utilisateur' => $user])->call('renvoyerInvitation')->assertHasNoErrors();
    expect($user->fresh()->derniereInvitation->statut())->toBe(InvitationCompte::EN_ATTENTE);

    Livewire::test('pages::utilisateurs.index')->set('filtreAcces', 'invitation_en_attente')->assertSee($user->email)
        ->set('filtreAcces', 'active')->assertDontSee($user->email);
});

it('enforces case-insensitive account e-mail uniqueness in the database', function (): void {
    User::factory()->create(['email' => 'unique@univ.tn']);

    expect(sqlState(fn () => User::factory()->create(['email' => 'UNIQUE@univ.tn'])))->toBe('23505');
});

// ------------------------------------------------------------------ Régularisation des comptes existants

it('reconciles existing data safely: provisions only conflict-free records, reports the rest, never overwrites a password', function (): void {
    Notification::fake();
    $libre = Etudiant::factory()->create(['email' => 'libre@univ.tn']);
    $conflit = Etudiant::factory()->create(['email' => 'pris@univ.tn']);
    $homonyme = User::factory()->create(['email' => 'pris@univ.tn']);
    $orphelin = User::factory()->avecRoles(Role::Etudiant)->create();
    $sansRole = User::factory()->create();
    $mauvaiseLiaison = Etudiant::factory()->create();
    $mauvaiseLiaison->user_id = $sansRole->id;
    $mauvaiseLiaison->save();
    $inactif = Enseignant::factory()->create(['actif' => false]);
    $motDePasse = $homonyme->password;

    $rapport = app(ReconciliationComptesService::class)->rapport();
    expect($rapport['etudiants_a_provisionner']->pluck('id')->all())->toBe([$libre->id])
        ->and($rapport['etudiants_conflit']->pluck('fiche.id')->all())->toBe([$conflit->id])
        ->and($rapport['comptes_sans_fiche']->pluck('id')->all())->toBe([$orphelin->id])
        ->and($rapport['fiches_role_manquant']->pluck('id')->all())->toBe([$mauvaiseLiaison->id])
        ->and($rapport['enseignants_a_provisionner']->pluck('id'))->not->toContain($inactif->id);

    $this->artisan('comptes:reconcilier')->assertSuccessful();
    expect($libre->fresh()->user_id)->toBeNull();

    $this->artisan('comptes:reconcilier', ['--provisionner' => true])->assertSuccessful();
    expect($libre->fresh()->user_id)->not->toBeNull()
        ->and($conflit->fresh()->user_id)->toBeNull()
        ->and($homonyme->fresh()->password)->toBe($motDePasse)
        ->and($homonyme->fresh()->roles())->toBe([])
        ->and($orphelin->fresh()->roles())->toBe([Role::Etudiant])
        ->and($sansRole->fresh()->roles())->toBe([])
        ->and($inactif->fresh()->user_id)->toBeNull();

    $this->actingAs(User::factory()->admin()->create());
    $this->get(route('utilisateurs.regularisation'))->assertOk()->assertSee('pris@univ.tn')->assertSee('Rôle manquant');
});

it('marks a legacy account as activated on its first successful login', function (): void {
    $legacy = User::factory()->create(['password' => 'Ancien-2026-long!']);
    expect($legacy->active_le)->toBeNull()->and($legacy->etatAcces())->toBe('non_suivi');

    $this->post(route('login.store'), ['email' => $legacy->email, 'password' => 'Ancien-2026-long!']);

    expect($legacy->fresh()->active_le)->not->toBeNull()->and($legacy->fresh()->derniere_connexion_le)->not->toBeNull()
        ->and($legacy->fresh()->password)->toBe($legacy->password);
});
