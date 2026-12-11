<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Requests\UpdateUtilisateurRequest;
use App\Models\Enseignant;
use App\Models\JournalAudit;
use App\Models\Programme;
use App\Models\User;
use App\Services\CompteEnseignantService;
use App\Services\InvitationCompteService;
use App\Services\JournalAuditService;
use App\Services\RoleService;
use App\Services\SessionsUtilisateurService;
use App\Services\UtilisateurService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Fiche d'un compte : identité, statut, rôles cumulables, périmètre de coordination, fiche enseignant liée,
 * sessions et historique. Chaque action revérifie UserPolicy (ou EnseignantPolicy) côté serveur.
 */
new #[Title('Utilisateur')] class extends Component {
    #[Locked]
    public int $utilisateurId;

    public string $name = '';
    public string $email = '';
    public string $programme_id = '';
    public string $enseignant_id = '';

    public function mount(User $utilisateur): void
    {
        Gate::authorize('view', $utilisateur);

        $this->utilisateurId = $utilisateur->id;
    }

    #[Computed]
    public function utilisateur(): User
    {
        return User::query()->with(['attributionsRoles.attributeur:id,name', 'enseignant', 'etudiant.classe:id,code', 'derniereInvitation'])->findOrFail($this->utilisateurId);
    }

    /**
     * @return Collection<int, Programme>
     */
    #[Computed]
    public function programmesCoordonnes(): Collection
    {
        return $this->utilisateur->programmesCoordonnes()->with('specialite', 'anneeUniversitaire')->orderBy('niveau')->get();
    }

    /**
     * @return Collection<int, Programme>
     */
    #[Computed]
    public function programmesDisponibles(): Collection
    {
        return Programme::query()->with('specialite', 'anneeUniversitaire')
            ->whereNotIn('id', $this->programmesCoordonnes->pluck('id'))
            ->where('statut', '!=', 'archive')
            ->orderBy('niveau')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, Enseignant>
     */
    #[Computed]
    public function enseignantsLibres(): Collection
    {
        return Enseignant::query()->whereNull('user_id')->where('actif', true)->orderBy('nom')->orderBy('prenom')->get(['id', 'nom', 'prenom']);
    }

    /**
     * @return Collection<int, JournalAudit>
     */
    #[Computed]
    public function historique(): Collection
    {
        return app(JournalAuditService::class)->pour($this->utilisateur, 30);
    }

    /**
     * @return Collection<int, array{ip: ?string, navigateur: string, derniere_activite: \Illuminate\Support\Carbon}>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return Gate::allows('update', $this->utilisateur) ? app(SessionsUtilisateurService::class)->lister($this->utilisateur) : collect();
    }

    public function ouvrirEdition(): void
    {
        Gate::authorize('update', $this->utilisateur);

        $this->resetValidation();
        $this->name = $this->utilisateur->name;
        $this->email = $this->utilisateur->email;
        Flux::modal('utilisateur-edition')->show();
    }

    public function enregistrer(): void
    {
        $utilisateur = $this->utilisateur;
        Gate::authorize('update', $utilisateur);

        $this->email = mb_strtolower(trim($this->email));
        $requete = ReglesFormulaire::pour(UpdateUtilisateurRequest::class, ['utilisateur' => $utilisateur], 'PUT');
        /** @var array{name: string, email: string} $donnees */
        $donnees = $this->validate(ReglesFormulaire::regles($requete, ['name', 'email']), ReglesFormulaire::messages($requete), ReglesFormulaire::attributs());

        app(UtilisateurService::class)->modifier($utilisateur, $donnees);

        Flux::modal('utilisateur-edition')->close();
        Flux::toast(variant: 'success', text: 'Compte modifié.');
        $this->rafraichir();
    }

    public function basculerStatut(): void
    {
        $utilisateur = $this->utilisateur;
        Gate::authorize('changerStatut', $utilisateur);

        app(UtilisateurService::class)->changerStatut($utilisateur, ! $utilisateur->actif);

        Flux::modal('utilisateur-statut')->close();
        Flux::toast(variant: 'success', text: $utilisateur->actif ? 'Compte réactivé.' : 'Compte désactivé : ses sessions sont fermées.');
        $this->rafraichir();
    }

    public function envoyerLien(): void
    {
        Gate::authorize('update', $this->utilisateur);

        app(UtilisateurService::class)->envoyerLienReinitialisation($this->utilisateur)
            ? Flux::toast(variant: 'success', text: 'Lien de réinitialisation envoyé à '.$this->utilisateur->email.'.')
            : Flux::toast(variant: 'warning', text: 'Lien non envoyé : une demande récente est déjà en cours.');
        $this->rafraichir();
    }

    public function renvoyerInvitation(): void
    {
        $utilisateur = $this->utilisateur;
        Gate::authorize('gererInvitation', $utilisateur);

        $invitation = app(InvitationCompteService::class)->inviter($utilisateur);
        $this->rafraichir();
        $invitation->refresh()->envoyee_le
            ? Flux::toast(variant: 'success', text: 'Nouvelle invitation envoyée à '.$utilisateur->email.' ; la précédente ne fonctionne plus.')
            : Flux::toast(variant: 'danger', text: 'L\'envoi du courriel a échoué. Vérifiez la configuration de messagerie puis renvoyez l\'invitation.');
    }

    public function revoquerInvitation(): void
    {
        $utilisateur = $this->utilisateur;
        Gate::authorize('gererInvitation', $utilisateur);

        app(InvitationCompteService::class)->revoquer($utilisateur, 'revoquee_par_administration');
        $this->rafraichir();
        Flux::toast(variant: 'success', text: 'Invitation révoquée : le lien envoyé ne fonctionne plus.');
    }

    public function revoquerSessions(): void
    {
        Gate::authorize('update', $this->utilisateur);

        $nombre = app(UtilisateurService::class)->revoquerSessions($this->utilisateur);

        Flux::toast(variant: 'success', text: $nombre.' session(s) fermée(s).');
        $this->rafraichir();
    }

    public function attribuer(string $code): void
    {
        $role = Role::from($code);
        Gate::authorize('attribuerRole', [$this->utilisateur, $role]);

        app(RoleService::class)->attribuer($this->utilisateur, $role);

        Flux::toast(variant: 'success', text: 'Rôle « '.$role->libelle().' » attribué.');
        $this->rafraichir();
    }

    public function retirer(string $code): void
    {
        $role = Role::from($code);
        Gate::authorize('attribuerRole', [$this->utilisateur, $role]);

        app(RoleService::class)->retirer($this->utilisateur, $role);

        Flux::toast(variant: 'success', text: 'Rôle « '.$role->libelle().' » retiré.');
        $this->rafraichir();
    }

    public function ajouterCoordination(): void
    {
        Gate::authorize('gererCoordination', $this->utilisateur);

        $this->validate(['programme_id' => ['required', 'integer', 'exists:programmes,id']], [], ReglesFormulaire::attributs());
        app(RoleService::class)->coordonner($this->utilisateur, Programme::query()->findOrFail((int) $this->programme_id));

        $this->programme_id = '';
        Flux::toast(variant: 'success', text: 'Programme confié.');
        $this->rafraichir();
    }

    public function retirerCoordination(int $programmeId): void
    {
        Gate::authorize('gererCoordination', $this->utilisateur);

        app(RoleService::class)->retirerCoordination($this->utilisateur, Programme::query()->findOrFail($programmeId));

        Flux::toast(variant: 'success', text: 'Programme retiré du périmètre.');
        $this->rafraichir();
    }

    public function lierEnseignant(): void
    {
        $this->validate(['enseignant_id' => ['required', 'integer', 'exists:enseignants,id']], [], ReglesFormulaire::attributs());
        $enseignant = Enseignant::query()->findOrFail((int) $this->enseignant_id);
        Gate::authorize('gererCompte', $enseignant);

        app(CompteEnseignantService::class)->lier($enseignant, $this->utilisateur);

        $this->enseignant_id = '';
        Flux::toast(variant: 'success', text: 'Fiche enseignant liée.');
        $this->rafraichir();
    }

    public function delierEnseignant(): void
    {
        $enseignant = $this->utilisateur->enseignant;
        abort_if($enseignant === null, 404);
        Gate::authorize('gererCompte', $enseignant);

        app(CompteEnseignantService::class)->delier($enseignant);

        Flux::toast(variant: 'success', text: 'Fiche enseignant déliée.');
        $this->rafraichir();
    }

    private function rafraichir(): void
    {
        unset($this->utilisateur, $this->programmesCoordonnes, $this->programmesDisponibles, $this->enseignantsLibres, $this->historique, $this->sessions);
    }
}; ?>

@php
    $u = $this->utilisateur;
    $libelleProgramme = fn (Programme $p): string => $p->niveau->value.($p->specialite ? ' · '.$p->specialite->intitule : '').($p->anneeUniversitaire ? ' · '.$p->anneeUniversitaire->libelle : '').' ('.$p->statut->libelle().')';
@endphp

<div>
    <x-ui.page-header
        :title="$u->name"
        description="Identité du compte, responsabilités (rôles) et accès effectifs."
        :breadcrumbs="[['label' => 'Utilisateurs', 'href' => route('utilisateurs.index')], ['label' => $u->name]]"
    >
        <x-slot:actions>
            <flux:button icon="arrow-left" :href="route('utilisateurs.index')" wire:navigate>Retour</flux:button>
            @can('update', $u)
                <flux:button icon="pencil-square" wire:click="ouvrirEdition">Modifier</flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="app-card p-5">
            <flux:heading>Compte</flux:heading>
            <dl class="mt-4 space-y-3 text-sm">
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">E-mail</dt>
                    <dd class="break-all font-medium">{{ $u->email }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Statut</dt>
                    <dd><flux:badge size="sm" :color="$u->actif ? 'green' : 'zinc'">{{ $u->actif ? 'Actif' : 'Désactivé' }}</flux:badge></dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Activation</dt>
                    <dd class="space-y-1">
                        <x-ui.etat-acces :user="$u" />
                        @if ($u->active_le)
                            <div class="tabular text-xs text-zinc-500 dark:text-zinc-400">Activé le {{ $u->active_le->format('d/m/Y H:i') }}</div>
                        @elseif ($u->derniereInvitation)
                            @php($inv = $u->derniereInvitation)
                            <div class="tabular text-xs text-zinc-500 dark:text-zinc-400">
                                Invitation créée le {{ $inv->created_at?->format('d/m/Y H:i') }}
                                · {{ $inv->envoyee_le ? 'envoyée le '.$inv->envoyee_le->format('d/m/Y H:i') : ($inv->echec_envoi_le ? 'envoi échoué le '.$inv->echec_envoi_le->format('d/m/Y H:i') : 'en cours d\'envoi') }}
                                · expire le {{ $inv->expire_le->format('d/m/Y H:i') }}
                            </div>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Dernière connexion</dt>
                    <dd class="tabular font-medium">{{ $u->derniere_connexion_le?->format('d/m/Y H:i') ?? 'Jamais (ou non suivie)' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Sécurité</dt>
                    <dd class="font-medium">
                        E-mail {{ $u->email_verified_at ? 'vérifié' : 'non vérifié' }} ·
                        Double authentification {{ $u->two_factor_confirmed_at ? 'activée' : 'non activée' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Créé le</dt>
                    <dd class="tabular font-medium">{{ $u->created_at?->format('d/m/Y') ?? '—' }}</dd>
                </div>
            </dl>

            @can('update', $u)
                <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-4">
                    @if ($u->active_le === null && $u->actif)
                        @can('gererInvitation', $u)
                            <flux:button size="sm" icon="envelope" wire:click="renvoyerInvitation" wire:confirm="Envoyer une nouvelle invitation d'activation à {{ $u->email }} ? La précédente ne fonctionnera plus.">{{ $u->derniereInvitation ? 'Renvoyer l\'invitation' : 'Envoyer une invitation' }}</flux:button>
                            @if ($u->derniereInvitation?->enAttente())
                                <flux:button size="sm" icon="no-symbol" wire:click="revoquerInvitation" wire:confirm="Révoquer l'invitation en cours ? Le lien envoyé ne fonctionnera plus.">Révoquer l'invitation</flux:button>
                            @endif
                        @endcan
                    @endif
                    @if ($u->active_le !== null || $u->derniereInvitation === null)
                        <flux:button size="sm" icon="key" wire:click="envoyerLien">Envoyer un lien de réinitialisation</flux:button>
                    @endif
                    <flux:button size="sm" icon="arrow-right-start-on-rectangle" wire:click="revoquerSessions">Fermer les sessions</flux:button>
                    @can('changerStatut', $u)
                        <flux:modal.trigger name="utilisateur-statut">
                            <flux:button size="sm" :variant="$u->actif ? 'danger' : 'primary'">{{ $u->actif ? 'Désactiver' : 'Réactiver' }}</flux:button>
                        </flux:modal.trigger>
                    @endcan
                </div>
            @endcan
        </section>

        <section class="app-card p-5 lg:col-span-2">
            <flux:heading>Rôles</flux:heading>
            <flux:text class="text-sm">Les rôles se cumulent. Un rôle verrouillé ne peut pas être modifié par votre compte (rôle système, ou votre propre compte).</flux:text>
            <flux:error name="role" />

            <ul class="mt-4 divide-y divide-line">
                @foreach (Role::cases() as $role)
                    @php($attribue = $u->aRole($role))
                    <li wire:key="role-{{ $role->value }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                @if ($attribue)
                                    <x-ui.badge-role :role="$role" />
                                @else
                                    <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">{{ $role->libelle() }}</span>
                                @endif
                            </div>
                            <flux:text class="text-xs">{{ $role->description() }}</flux:text>
                        </div>
                        @can('attribuerRole', [$u, $role])
                            @if ($attribue)
                                <flux:button size="sm" variant="ghost" icon="minus-circle" wire:click="retirer('{{ $role->value }}')" wire:confirm="Retirer le rôle « {{ $role->libelle() }} » ? Les sessions du compte seront fermées.">Retirer</flux:button>
                            @else
                                <flux:button size="sm" icon="plus-circle" wire:click="attribuer('{{ $role->value }}')">Attribuer</flux:button>
                            @endif
                        @else
                            <flux:icon.lock-closed variant="micro" class="text-zinc-400" aria-label="Non modifiable par votre compte" />
                        @endcan
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @if ($u->aRole(Role::Coordinateur))
            <section class="app-card p-5">
                <flux:heading>Programmes coordonnés</flux:heading>
                <flux:text class="text-sm">Le coordinateur ne voit et ne soumet à la revue que ces programmes.</flux:text>
                <flux:error name="programme_id" />

                @forelse ($this->programmesCoordonnes as $programme)
                    <div wire:key="coord-{{ $programme->id }}" class="mt-3 flex items-center justify-between gap-2 text-sm">
                        <flux:link :href="route('programmes.show', $programme)" wire:navigate>{{ $libelleProgramme($programme) }}</flux:link>
                        @can('gererCoordination', $u)
                            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="retirerCoordination({{ $programme->id }})" aria-label="Retirer ce programme" />
                        @endcan
                    </div>
                @empty
                    <flux:text class="mt-3 text-sm">Aucun programme confié : ce rôle ne donne encore accès à rien.</flux:text>
                @endforelse

                @can('gererCoordination', $u)
                    <form wire:submit="ajouterCoordination" class="mt-4 flex gap-2">
                        <flux:select wire:model="programme_id" aria-label="Programme à confier" class="flex-1">
                            <flux:select.option value="">Choisir un programme</flux:select.option>
                            @foreach ($this->programmesDisponibles as $programme)
                                <flux:select.option :value="$programme->id" wire:key="dispo-{{ $programme->id }}">{{ $libelleProgramme($programme) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:button type="submit" icon="plus">Confier</flux:button>
                    </form>
                @endcan
            </section>
        @endif

        <section class="app-card p-5">
            <flux:heading>Profil académique</flux:heading>
            <flux:error name="user_id" />
            @if ($u->etudiant)
                <div class="mt-3 text-sm">
                    Fiche étudiant :
                    @can('view', $u->etudiant)
                        <flux:link :href="route('etudiants.show', $u->etudiant)" wire:navigate>{{ $u->etudiant->prenom }} {{ $u->etudiant->nom }}</flux:link>
                    @else
                        <span class="font-medium">{{ $u->etudiant->prenom }} {{ $u->etudiant->nom }}</span>
                    @endcan
                    · {{ $u->etudiant->classe->code }}
                    @unless ($u->aRole(Role::Etudiant))
                        <flux:badge size="sm" color="amber">Rôle « Étudiant » manquant</flux:badge>
                    @endunless
                </div>
            @endif
            @if ($u->enseignant)
                <div class="mt-3 flex items-center justify-between gap-2 text-sm">
                    <span>Fiche enseignant : <span class="font-medium">{{ $u->enseignant->prenom }} {{ $u->enseignant->nom }}</span></span>
                    @can('gererCompte', $u->enseignant)
                        <flux:button size="sm" variant="ghost" wire:click="delierEnseignant" wire:confirm="Délier cette fiche enseignant du compte ?">Délier</flux:button>
                    @endcan
                </div>
            @elseif ($u->aRole(Role::Enseignant) && auth()->user()->aPermission(Permission::StructureGerer))
                <form wire:submit="lierEnseignant" class="mt-3 flex gap-2">
                    <flux:select wire:model="enseignant_id" aria-label="Fiche enseignant à lier" class="flex-1">
                        <flux:select.option value="">Choisir une fiche enseignant non liée</flux:select.option>
                        @foreach ($this->enseignantsLibres as $enseignant)
                            <flux:select.option :value="$enseignant->id" wire:key="ens-{{ $enseignant->id }}">{{ $enseignant->nom }} {{ $enseignant->prenom }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button type="submit" icon="link">Lier</flux:button>
                </form>
            @elseif (! $u->etudiant)
                <flux:text class="mt-3 text-sm">Aucune fiche liée. Une fiche enseignant ne peut être liée qu'à un compte ayant le rôle « Enseignant » ; une fiche étudiant se lie depuis la fiche de l'étudiant.</flux:text>
            @endif
        </section>

        @can('update', $u)
            <section class="app-card p-5">
                <flux:heading>Sessions ouvertes</flux:heading>
                @forelse ($this->sessions as $session)
                    <div class="mt-3 text-sm">
                        <span class="tabular">{{ $session['derniere_activite']->format('d/m/Y H:i') }}</span>
                        · {{ $session['ip'] ?? 'IP inconnue' }}
                        <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $session['navigateur'] }}</div>
                    </div>
                @empty
                    <flux:text class="mt-3 text-sm">Aucune session enregistrée.</flux:text>
                @endforelse
            </section>
        @endcan

        <section class="app-card p-5">
            <flux:heading>Historique du compte</flux:heading>
            @forelse ($this->historique as $entree)
                <div wire:key="hist-{{ $entree->id }}" class="mt-3 flex flex-wrap gap-x-2 text-sm">
                    <span class="tabular text-zinc-500 dark:text-zinc-400">{{ $entree->created_at->format('d/m/Y H:i') }}</span>
                    <span class="font-medium">{{ $entree->user?->name ?? 'Système' }}</span>
                    <span>
                        @switch($entree->action)
                            @case('role.attribue') a attribué « {{ Role::tryFrom($entree->details['role'] ?? '')?->libelle() }} » @break
                            @case('role.retire') a retiré « {{ Role::tryFrom($entree->details['role'] ?? '')?->libelle() }} » @break
                            @case('coordination.ajoutee') a confié le programme n° {{ $entree->details['programme_id'] ?? '' }} @break
                            @case('coordination.retiree') a retiré le programme n° {{ $entree->details['programme_id'] ?? '' }} @break
                            @case('utilisateur.cree') a créé le compte @break
                            @case('utilisateur.modifie') a modifié le compte @break
                            @case('utilisateur.active') a réactivé le compte @break
                            @case('utilisateur.desactive') a désactivé le compte @break
                            @case('utilisateur.lien_reinitialisation') a envoyé un lien de réinitialisation @break
                            @case('compte.invitation_creee') a créé une invitation d'activation @break
                            @case('compte.invitation_echec') — échec d'envoi de l'invitation @break
                            @case('compte.invitation_revoquee') a révoqué l'invitation ({{ $entree->details['motif'] ?? '' }}) @break
                            @case('compte.active') — compte activé ({{ ['reinitialisation' => 'réinitialisation du mot de passe', 'connexion' => 'première connexion suivie'][$entree->details['origine'] ?? ''] ?? 'invitation' }}) @break
                            @case('utilisateur.sessions_revoquees') a fermé les sessions @break
                            @default {{ $entree->action }}
                        @endswitch
                    </span>
                </div>
            @empty
                <flux:text class="mt-3 text-sm">Aucune action enregistrée pour ce compte.</flux:text>
            @endforelse
        </section>
    </div>

    <flux:modal name="utilisateur-edition" class="w-full md:w-lg">
        <form wire:submit="enregistrer" class="space-y-6">
            <div>
                <flux:heading size="lg">Modifier le compte</flux:heading>
                <flux:subheading>Un changement d'e-mail ferme les sessions du compte et exige une nouvelle vérification.</flux:subheading>
            </div>
            <flux:input wire:model="name" label="Nom" required autocomplete="off" />
            <flux:input wire:model="email" type="email" label="Adresse e-mail" required autocomplete="off" />
            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-modal name="utilisateur-statut" :title="$u->actif ? 'Désactiver ce compte ?' : 'Réactiver ce compte ?'" :confirm-label="$u->actif ? 'Désactiver' : 'Réactiver'" wire:click="basculerStatut">
        @if ($u->actif)
            {{ $u->name }} ne pourra plus se connecter et ses sessions seront fermées. Ses rôles et son historique sont conservés.
        @else
            {{ $u->name }} pourra de nouveau se connecter avec ses rôles actuels.
        @endif
    </x-ui.confirm-modal>
</div>
