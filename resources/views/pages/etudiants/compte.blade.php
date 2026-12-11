<?php

use App\Enums\Role;
use App\Models\Etudiant;
use App\Models\User;
use App\Services\CompteEtudiantService;
use App\Services\InvitationCompteService;
use App\Services\ProvisionnementCompteService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Compte de connexion d'une fiche étudiant : provisionné à la création de la fiche (ProvisionnementCompteService) ;
 * ici, état d'activation, création du compte d'une fiche antérieure, renvoi de l'invitation, et liaison explicite
 * (même règle que D09) d'un compte existant. Aucun rapprochement par nom ou par e-mail.
 */
new class extends Component {
    #[Locked]
    public int $etudiantId;

    public string $user_id = '';

    public function mount(Etudiant $etudiant): void
    {
        Gate::authorize('view', $etudiant);

        $this->etudiantId = $etudiant->id;
    }

    #[Computed]
    public function etudiant(): Etudiant
    {
        return Etudiant::query()->with(['user:id,name,email,actif,active_le,derniere_connexion_le', 'user.derniereInvitation'])->findOrFail($this->etudiantId);
    }

    /** Compte existant qui porte déjà l'adresse de la fiche (conflit à résoudre par une personne). */
    #[Computed]
    public function compteHomonyme(): ?User
    {
        return $this->etudiant->user_id === null ? app(ProvisionnementCompteService::class)->compteHomonyme($this->etudiant->email) : null;
    }

    public function provisionner(): void
    {
        $etudiant = Etudiant::query()->findOrFail($this->etudiantId);
        Gate::authorize('gererCompte', $etudiant);

        $resultat = app(ProvisionnementCompteService::class)->etudiant($etudiant);
        unset($this->etudiant, $this->comptesEligibles, $this->compteHomonyme);
        $this->toastResultat($resultat);
    }

    public function renvoyerInvitation(): void
    {
        $etudiant = Etudiant::query()->with('user')->findOrFail($this->etudiantId);
        Gate::authorize('gererCompte', $etudiant);

        $invitation = app(InvitationCompteService::class)->inviter($etudiant->user ?? abort(404));
        unset($this->etudiant);
        $invitation->refresh()->envoyee_le
            ? Flux::toast(variant: 'success', text: 'Nouvelle invitation envoyée à '.$etudiant->user->email.' ; la précédente ne fonctionne plus.')
            : Flux::toast(variant: 'danger', text: 'L\'envoi du courriel a échoué. Vérifiez la configuration de messagerie puis renvoyez l\'invitation.');
    }

    private function toastResultat(string $resultat): void
    {
        $invitation = $this->etudiant->user?->derniereInvitation;

        match (true) {
            $resultat === ProvisionnementCompteService::CONFLIT_EMAIL => Flux::toast(variant: 'warning', text: 'Aucun compte créé : cette adresse appartient déjà à un compte. Vérifiez qu\'il s\'agit bien de cet étudiant avant de le lier.'),
            $resultat === ProvisionnementCompteService::DEJA_LIE => Flux::toast(text: 'La fiche a déjà un compte.'),
            $invitation?->envoyee_le !== null => Flux::toast(variant: 'success', text: 'Compte créé et invitation envoyée.'),
            default => Flux::toast(variant: 'danger', text: 'Compte créé, mais l\'envoi de l\'invitation a échoué : renvoyez-la après vérification de la messagerie.'),
        };
    }

    /**
     * Comptes actifs ayant le rôle étudiant et sans fiche liée.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function comptesEligibles(): Collection
    {
        return User::query()->where('actif', true)
            ->whereHas('attributionsRoles', fn ($q) => $q->where('role', Role::Etudiant->value))
            ->doesntHave('etudiant')
            ->orderBy('name')->get(['id', 'name', 'email']);
    }

    public function demanderLiaison(): void
    {
        Gate::authorize('gererCompte', $this->etudiant);
        Gate::authorize('viewAny', User::class);

        $this->validate(
            ['user_id' => ['bail', 'required', 'integer', 'exists:users,id']],
            ['user_id.required' => 'Choisissez un compte.', 'user_id.exists' => 'Ce compte n\'existe pas.', 'user_id.integer' => 'Choisissez un compte.'],
        );

        Flux::modal('etudiant-liaison')->show();
    }

    public function lier(): void
    {
        $etudiant = Etudiant::query()->findOrFail($this->etudiantId);
        Gate::authorize('gererCompte', $etudiant);
        Gate::authorize('viewAny', User::class);
        Flux::modal('etudiant-liaison')->close();

        app(CompteEtudiantService::class)->lier($etudiant, User::query()->findOrFail((int) $this->user_id));

        $this->user_id = '';
        unset($this->etudiant, $this->comptesEligibles);
        Flux::toast(variant: 'success', text: 'Compte lié à la fiche.');
    }

    public function demanderDeliaison(): void
    {
        Gate::authorize('gererCompte', $this->etudiant);

        Flux::modal('etudiant-deliaison')->show();
    }

    public function delier(): void
    {
        $etudiant = Etudiant::query()->findOrFail($this->etudiantId);
        Gate::authorize('gererCompte', $etudiant);
        Flux::modal('etudiant-deliaison')->close();

        app(CompteEtudiantService::class)->delier($etudiant);

        unset($this->etudiant, $this->comptesEligibles);
        Flux::toast(variant: 'success', text: 'Compte délié. La fiche, les inscriptions et les notes sont conservées.');
    }
}; ?>

<section class="app-card mt-6 space-y-3 p-5">
    @php($etudiant = $this->etudiant)
    <flux:heading>Compte de connexion</flux:heading>

    @if ($etudiant->user_id)
        <div class="flex flex-wrap items-center gap-2">
            <flux:badge size="sm" color="blue" icon="link">Compte lié</flux:badge>
            @if ($etudiant->user && auth()->user()->can('view', $etudiant->user))
                <flux:link :href="route('utilisateurs.show', $etudiant->user)" wire:navigate>{{ $etudiant->user->name }}</flux:link>
            @endif
            @if ($etudiant->user)
                <flux:text class="break-all text-sm">{{ $etudiant->user->email }}</flux:text>
                <x-ui.etat-acces :user="$etudiant->user" />
            @endif
        </div>
        <flux:text class="text-sm">L'étudiant consulte son propre dossier avec ce compte, après l'avoir activé avec le lien reçu par courriel. Délier le compte ne modifie ni la fiche, ni les inscriptions, ni les notes.</flux:text>
        @can('gererCompte', $etudiant)
            <div class="flex flex-wrap gap-2">
                @if ($etudiant->user && $etudiant->user->actif && $etudiant->user->active_le === null)
                    <flux:button size="sm" icon="envelope" wire:click="renvoyerInvitation" wire:confirm="Envoyer une nouvelle invitation d'activation ? La précédente ne fonctionnera plus.">Renvoyer l'invitation</flux:button>
                @endif
                <flux:button size="sm" icon="link-slash" wire:click="demanderDeliaison">Délier le compte</flux:button>
            </div>
        @endcan
    @else
        @if ($this->compteHomonyme)
            <flux:callout icon="exclamation-triangle" variant="warning">
                <flux:callout.heading>Adresse déjà utilisée par un compte</flux:callout.heading>
                <flux:callout.text>Un compte existe déjà avec l'adresse {{ $etudiant->email }}. Il n'est jamais lié automatiquement : vérifiez qu'il appartient bien à cet étudiant puis liez-le ci-dessous, ou corrigez l'une des deux adresses.</flux:callout.text>
            </flux:callout>
        @else
            <flux:text class="text-sm">Aucun compte lié (fiche antérieure au provisionnement automatique, ou compte délié).</flux:text>
            @can('gererCompte', $etudiant)
                <flux:button size="sm" variant="primary" icon="user-plus" wire:click="provisionner" wire:confirm="Créer le compte de connexion de cet étudiant et lui envoyer une invitation d'activation à {{ $etudiant->email }} ?">Créer le compte et envoyer l'invitation</flux:button>
            @endcan
        @endif
        @can('gererCompte', $etudiant)
            @can('viewAny', App\Models\User::class)
                @if ($this->comptesEligibles->isEmpty())
                    <flux:text class="text-sm">Aucun compte existant à lier (comptes ayant le rôle « Étudiant » et sans fiche).</flux:text>
                @else
                    <form wire:submit="demanderLiaison" class="flex flex-col gap-2 sm:flex-row sm:items-start">
                        <div class="flex-1">
                            <flux:select wire:model="user_id" aria-label="Compte à lier">
                                <flux:select.option value="">Choisir un compte étudiant</flux:select.option>
                                @foreach ($this->comptesEligibles as $compte)
                                    <flux:select.option :value="$compte->id" wire:key="compte-{{ $compte->id }}">{{ $compte->name }} — {{ $compte->email }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:error name="user_id" />
                        </div>
                        <flux:button type="submit" size="sm" icon="link">Lier</flux:button>
                    </form>
                @endif
            @else
                <flux:text class="text-sm">Le choix d'un compte exige la consultation des comptes utilisateurs (administrateur académique).</flux:text>
            @endcan
        @endcan
    @endif

    <x-ui.confirm-modal name="etudiant-liaison" title="Lier ce compte à la fiche ?" confirm-label="Lier le compte" wire:click="lier">
        @php($compteChoisi = $this->comptesEligibles->firstWhere('id', (int) $user_id))
        @if ($compteChoisi)
            Le compte « {{ $compteChoisi->name }} » ({{ $compteChoisi->email }}) pourra consulter le dossier de {{ $etudiant->prenom }} {{ $etudiant->nom }}.
        @endif
    </x-ui.confirm-modal>

    <x-ui.confirm-modal name="etudiant-deliaison" title="Délier le compte de cette fiche ?" confirm-label="Délier" wire:click="delier">
        Le compte ne pourra plus consulter ce dossier. La fiche, ses inscriptions et ses notes sont conservées ; le compte n'est ni supprimé ni désactivé.
    </x-ui.confirm-modal>
</section>
