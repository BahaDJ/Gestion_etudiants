<?php

use App\Enums\Role;
use App\Http\Requests\LierCompteEnseignantRequest;
use App\Http\Requests\UpdateEnseignantRequest;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\User;
use App\Services\CompteEnseignantService;
use App\Services\EnseignantService;
use App\Services\InvitationCompteService;
use App\Services\ProvisionnementCompteService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Fiche enseignant : profil, compte lié (D09, via CompteEnseignantService), matières dont il est responsable
 * et historique de ses affectations. Les affectations se gèrent depuis le programme (une seule source).
 */
new #[Title('Fiche enseignant')] class extends Component {
    use WithPagination;

    #[Locked]
    public int $enseignantId;

    public string $nom = '';
    public string $prenom = '';
    public string $email = '';

    public string $user_id = '';

    public function mount(Enseignant $enseignant): void
    {
        Gate::authorize('view', $enseignant);

        $this->enseignantId = $enseignant->id;
    }

    #[Computed]
    public function enseignant(): Enseignant
    {
        return app(EnseignantService::class)->charger(Enseignant::query()->with(['user:id,name,email,actif,active_le,derniere_connexion_le', 'user.derniereInvitation'])->findOrFail($this->enseignantId));
    }

    /** Compte existant qui porte déjà l'adresse de la fiche (conflit à résoudre par une personne). */
    #[Computed]
    public function compteHomonyme(): ?User
    {
        return $this->enseignant->user_id === null ? app(ProvisionnementCompteService::class)->compteHomonyme($this->enseignant->email) : null;
    }

    public function provisionner(): void
    {
        $enseignant = Enseignant::query()->findOrFail($this->enseignantId);
        Gate::authorize('gererCompte', $enseignant);

        if (! $enseignant->actif) {
            throw ValidationException::withMessages(['user_id' => 'Fiche désactivée : aucun compte n\'est créé pour un enseignant inactif.']);
        }

        $resultat = app(ProvisionnementCompteService::class)->enseignant($enseignant);
        unset($this->enseignant, $this->comptesEligibles, $this->compteHomonyme);
        $invitation = $this->enseignant->user?->derniereInvitation;

        match (true) {
            $resultat === ProvisionnementCompteService::CONFLIT_EMAIL => Flux::toast(variant: 'warning', text: 'Aucun compte créé : cette adresse appartient déjà à un compte. Vérifiez qu\'il s\'agit bien de cet enseignant avant de le lier.'),
            $resultat === ProvisionnementCompteService::DEJA_LIE => Flux::toast(text: 'La fiche a déjà un compte.'),
            $invitation?->envoyee_le !== null => Flux::toast(variant: 'success', text: 'Compte créé et invitation envoyée.'),
            default => Flux::toast(variant: 'danger', text: 'Compte créé, mais l\'envoi de l\'invitation a échoué : renvoyez-la après vérification de la messagerie.'),
        };
    }

    public function renvoyerInvitation(): void
    {
        $enseignant = Enseignant::query()->with('user')->findOrFail($this->enseignantId);
        Gate::authorize('gererCompte', $enseignant);

        $invitation = app(InvitationCompteService::class)->inviter($enseignant->user ?? abort(404));
        unset($this->enseignant);
        $invitation->refresh()->envoyee_le
            ? Flux::toast(variant: 'success', text: 'Nouvelle invitation envoyée à '.$enseignant->user->email.' ; la précédente ne fonctionne plus.')
            : Flux::toast(variant: 'danger', text: 'L\'envoi du courriel a échoué. Vérifiez la configuration de messagerie puis renvoyez l\'invitation.');
    }

    /**
     * @return Collection<int, Matiere>
     */
    #[Computed]
    public function matieres(): Collection
    {
        return Matiere::query()->where('enseignant_id', $this->enseignantId)->orderByRaw('lower(intitule)')->get(['id', 'intitule', 'coefficient']);
    }

    #[Computed]
    public function affectations(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', AffectationEnseignant::class);

        return AffectationEnseignant::query()->where('enseignant_id', $this->enseignantId)
            ->with('programmeMatiere.matiere:id,intitule', 'programmeMatiere.unite.programme.specialite', 'programmeMatiere.unite.programme.anneeUniversitaire')
            ->orderByDesc('date_debut')->orderByDesc('id')
            ->paginate(15);
    }

    /**
     * Comptes actifs ayant le rôle enseignant et sans fiche liée. Jamais de rapprochement par e-mail.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function comptesEligibles(): Collection
    {
        return User::query()->where('actif', true)
            ->whereHas('attributionsRoles', fn ($q) => $q->where('role', Role::Enseignant->value))
            ->doesntHave('enseignant')
            ->orderBy('name')->get(['id', 'name', 'email']);
    }

    public function ouvrirEdition(): void
    {
        Gate::authorize('update', $this->enseignant);

        $this->resetValidation();
        $this->nom = $this->enseignant->nom;
        $this->prenom = $this->enseignant->prenom;
        $this->email = $this->enseignant->email;
        Flux::modal('enseignant-edition')->show();
    }

    public function modifier(): void
    {
        $enseignant = Enseignant::query()->findOrFail($this->enseignantId);
        Gate::authorize('update', $enseignant);

        $this->nom = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->nom) ?? '');
        $this->prenom = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->prenom) ?? '');
        $this->email = mb_strtolower(trim($this->email));
        $requete = ReglesFormulaire::pour(UpdateEnseignantRequest::class, ['enseignant' => $enseignant], 'PUT');
        /** @var array{nom: string, prenom: string, email: string} $donnees */
        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, ['nom', 'prenom', 'email']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        app(EnseignantService::class)->modifier($enseignant, $donnees);

        unset($this->enseignant);
        Flux::modal('enseignant-edition')->close();
        Flux::toast(variant: 'success', text: 'Fiche modifiée.');
    }

    public function demanderChangementStatut(): void
    {
        Gate::authorize('changerStatut', $this->enseignant);

        Flux::modal('enseignant-statut')->show();
    }

    public function changerStatut(): void
    {
        $enseignant = Enseignant::query()->findOrFail($this->enseignantId);
        Gate::authorize('changerStatut', $enseignant);
        Flux::modal('enseignant-statut')->close();

        try {
            app(EnseignantService::class)->changerStatut($enseignant, ! $enseignant->actif);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', heading: 'Désactivation impossible', text: (string) collect($e->errors())->flatten()->first());

            return;
        }

        unset($this->enseignant);
        Flux::toast(variant: 'success', text: $enseignant->actif ? 'Fiche désactivée.' : 'Fiche réactivée.');
    }

    public function demanderLiaison(): void
    {
        $enseignant = Enseignant::query()->findOrFail($this->enseignantId);
        Gate::authorize('gererCompte', $enseignant);
        Gate::authorize('viewAny', User::class);

        $requete = ReglesFormulaire::pour(LierCompteEnseignantRequest::class, ['enseignant' => $enseignant], 'PUT');
        $this->validate(['user_id' => $requete->rules()['user_id']], ['user_id.required' => 'Choisissez un compte.'], ReglesFormulaire::attributs());

        Flux::modal('enseignant-liaison')->show();
    }

    public function lier(): void
    {
        $enseignant = Enseignant::query()->findOrFail($this->enseignantId);
        Gate::authorize('gererCompte', $enseignant);
        Gate::authorize('viewAny', User::class);
        Flux::modal('enseignant-liaison')->close();

        // Le service vérifie le rôle « enseignant » et l'unicité de la liaison (verrou, D09).
        app(CompteEnseignantService::class)->lier($enseignant, User::query()->findOrFail((int) $this->user_id));

        $this->user_id = '';
        unset($this->enseignant, $this->comptesEligibles);
        Flux::toast(variant: 'success', text: 'Compte lié à la fiche.');
    }

    public function demanderDeliaison(): void
    {
        Gate::authorize('gererCompte', $this->enseignant);

        Flux::modal('enseignant-deliaison')->show();
    }

    public function delier(): void
    {
        $enseignant = Enseignant::query()->findOrFail($this->enseignantId);
        Gate::authorize('gererCompte', $enseignant);
        Flux::modal('enseignant-deliaison')->close();

        app(CompteEnseignantService::class)->delier($enseignant);

        unset($this->enseignant, $this->comptesEligibles);
        Flux::toast(variant: 'success', text: 'Compte délié. La fiche et ses affectations sont conservées.');
    }
}; ?>

<div>
    @php($enseignant = $this->enseignant)

    <x-ui.page-header
        :title="$enseignant->prenom.' '.$enseignant->nom"
        description="Fiche enseignant, compte de connexion et affectations."
        :breadcrumbs="[['label' => 'Enseignants', 'href' => route('enseignants.index')], ['label' => $enseignant->prenom.' '.$enseignant->nom]]"
    >
        <x-slot:actions>
            @can('update', $enseignant)
                <flux:button icon="pencil-square" wire:click="ouvrirEdition">Modifier</flux:button>
            @endcan
            @can('changerStatut', $enseignant)
                <flux:button :icon="$enseignant->actif ? 'no-symbol' : 'arrow-uturn-left'" wire:click="demanderChangementStatut">
                    {{ $enseignant->actif ? 'Désactiver' : 'Réactiver' }}
                </flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 mb-6 sm:grid-cols-3">
        <x-ui.stat-card label="Affectations en cours ou à venir" :value="$enseignant->affectations_en_cours_count" icon="arrows-right-left" />
        <x-ui.stat-card label="Affectations (historique complet)" :value="$enseignant->affectations_count" icon="clock" />
        <x-ui.stat-card label="Matières dont il est responsable" :value="$enseignant->matieres_count" icon="book-open" />
    </div>

    <div class="grid gap-4 mb-6 lg:grid-cols-2">
        <div class="p-5 space-y-3 app-card">
            <flux:heading size="lg">Profil</flux:heading>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-zinc-500 dark:text-zinc-400">Nom</dt><dd class="font-medium">{{ $enseignant->nom }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">Prénom</dt><dd class="font-medium">{{ $enseignant->prenom }}</dd></div>
                <div><dt class="text-zinc-500 dark:text-zinc-400">E-mail de la fiche</dt><dd class="font-medium break-all">{{ $enseignant->email }}</dd></div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Statut</dt>
                    <dd>
                        @if ($enseignant->actif)
                            <flux:badge size="sm" color="green">Actif</flux:badge>
                        @else
                            <flux:badge size="sm" color="zinc">Inactif</flux:badge>
                        @endif
                    </dd>
                </div>
            </dl>
            @unless ($enseignant->actif)
                <flux:text class="text-sm">Une fiche inactive ne peut plus recevoir de nouvelle affectation. Son historique est conservé.</flux:text>
            @endunless
        </div>

        <div class="p-5 space-y-3 app-card">
            <flux:heading size="lg">Compte de connexion</flux:heading>
            @if ($enseignant->user_id)
                <div class="flex flex-wrap items-center gap-2">
                    <flux:badge size="sm" color="blue" icon="link">Compte lié</flux:badge>
                    @if ($enseignant->user && auth()->user()->can('view', $enseignant->user))
                        <flux:link :href="route('utilisateurs.show', $enseignant->user)" wire:navigate>{{ $enseignant->user->name }}</flux:link>
                    @endif
                    @if ($enseignant->user)
                        <flux:text class="text-sm break-all">{{ $enseignant->user->email }}</flux:text>
                        <x-ui.etat-acces :user="$enseignant->user" />
                    @endif
                </div>
                <flux:text class="text-sm">L'enseignant consulte ses propres affectations avec ce compte, après l'avoir activé avec le lien reçu par courriel. Délier le compte ne modifie ni la fiche ni les affectations.</flux:text>
                @can('gererCompte', $enseignant)
                    <div class="flex flex-wrap gap-2">
                        @if ($enseignant->user && $enseignant->user->actif && $enseignant->user->active_le === null)
                            <flux:button size="sm" icon="envelope" wire:click="renvoyerInvitation" wire:confirm="Envoyer une nouvelle invitation d'activation ? La précédente ne fonctionnera plus.">Renvoyer l'invitation</flux:button>
                        @endif
                        <flux:button size="sm" icon="link-slash" wire:click="demanderDeliaison">Délier le compte</flux:button>
                    </div>
                @endcan
            @else
                <flux:error name="user_id" />
                @if ($this->compteHomonyme)
                    <flux:callout icon="exclamation-triangle" variant="warning">
                        <flux:callout.heading>Adresse déjà utilisée par un compte</flux:callout.heading>
                        <flux:callout.text>Un compte existe déjà avec l'adresse {{ $enseignant->email }}. Il n'est jamais lié automatiquement : vérifiez qu'il appartient bien à cet enseignant puis liez-le ci-dessous, ou corrigez l'une des deux adresses.</flux:callout.text>
                    </flux:callout>
                @else
                    <flux:text class="text-sm">Aucun compte lié (fiche antérieure au provisionnement automatique, ou compte délié).</flux:text>
                    @can('gererCompte', $enseignant)
                        @if ($enseignant->actif)
                            <flux:button size="sm" variant="primary" icon="user-plus" wire:click="provisionner" wire:confirm="Créer le compte de connexion de cet enseignant et lui envoyer une invitation d'activation à {{ $enseignant->email }} ?">Créer le compte et envoyer l'invitation</flux:button>
                        @endif
                    @endcan
                @endif
                @can('gererCompte', $enseignant)
                    @can('viewAny', App\Models\User::class)
                        @if ($this->comptesEligibles->isEmpty())
                            <flux:text class="text-sm">Aucun compte existant à lier (comptes ayant le rôle « Enseignant » et sans fiche).</flux:text>
                        @else
                            <form wire:submit="demanderLiaison" class="flex flex-col gap-2 sm:flex-row sm:items-start">
                                <div class="flex-1">
                                    <flux:select wire:model="user_id" aria-label="Compte à lier">
                                        <flux:select.option value="">Choisir un compte enseignant</flux:select.option>
                                        @foreach ($this->comptesEligibles as $compte)
                                            <flux:select.option :value="$compte->id" wire:key="compte-{{ $compte->id }}">{{ $compte->name }} — {{ $compte->email }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:error name="user_id" />
                                </div>
                                <flux:button type="submit" size="sm" icon="link">Lier</flux:button>
                            </form>
                        @endif
                    @endcan
                @endcan
            @endif
        </div>
    </div>

    <div class="mb-6 app-card">
        <div class="app-toolbar">
            <flux:heading size="lg">Affectations d'enseignement</flux:heading>
            <flux:text class="text-sm">Historique complet. Les affectations se créent et se remplacent depuis la page du programme concerné.</flux:text>
        </div>
        <div wire:loading.class="opacity-60" wire:target="gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->affectations->isEmpty())
                <x-ui.empty-state icon="arrows-right-left" title="Aucune affectation" description="Cet enseignant n'a encore été affecté à aucune matière d'un programme." />
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Matière</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">Programme</flux:table.column>
                            <flux:table.column>Période</flux:table.column>
                            <flux:table.column class="hidden sm:table-cell">État</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->affectations as $affectation)
                                @php($programme = $affectation->programmeMatiere?->unite?->programme)
                                <flux:table.row :key="$affectation->id">
                                    <flux:table.cell variant="strong">{{ $affectation->programmeMatiere?->matiere?->intitule ?? '—' }}</flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">
                                        @if ($programme)
                                            @can('view', $programme)
                                                <flux:link :href="route('programmes.show', $programme)" wire:navigate>{{ $programme->libelleCourt() }}</flux:link>
                                            @else
                                                {{ $programme->libelleCourt() }}
                                            @endcan
                                        @else
                                            —
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell class="tabular">
                                        {{ $affectation->date_debut->format('d/m/Y') }} → {{ $affectation->date_fin?->format('d/m/Y') ?? 'sans date de fin' }}
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden sm:table-cell">
                                        @php($etat = $affectation->etat())
                                        <flux:badge size="sm" :color="$etat->couleur()">{{ $etat->libelle() }}</flux:badge>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->affectations" class="app-card-footer" />
            @endif
        </div>
    </div>

    <div class="app-card">
        <div class="app-toolbar">
            <flux:heading size="lg">Matières dont il est responsable</flux:heading>
        </div>
        @if ($this->matieres->isEmpty())
            <x-ui.empty-state icon="book-open" title="Aucune matière" description="Cet enseignant n'est responsable d'aucune matière." />
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($this->matieres as $matiere)
                    <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" wire:key="mat-{{ $matiere->id }}">
                        <flux:link :href="route('matieres.show', $matiere)" wire:navigate>{{ $matiere->intitule }}</flux:link>
                        <span class="tabular text-zinc-500 dark:text-zinc-400">Coef. {{ $matiere->coefficient === null ? '—' : number_format((float) $matiere->coefficient, 2, ',', ' ') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <flux:modal name="enseignant-edition" class="w-full md:w-lg">
        <form wire:submit="modifier" class="space-y-6">
            <div>
                <flux:heading size="lg">Modifier la fiche</flux:heading>
                <flux:subheading>Ne modifie ni le compte de connexion lié, ni les affectations.</flux:subheading>
            </div>

            <flux:input wire:model="nom" label="Nom" required maxlength="100" autocomplete="off" />
            <flux:input wire:model="prenom" label="Prénom" required maxlength="100" autocomplete="off" />
            <flux:input wire:model="email" type="email" label="Adresse e-mail de la fiche" required maxlength="255" autocomplete="off" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="modifier">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-modal name="enseignant-statut" :title="$enseignant->actif ? 'Désactiver cette fiche ?' : 'Réactiver cette fiche ?'" :confirm-label="$enseignant->actif ? 'Désactiver' : 'Réactiver'" wire:click="changerStatut">
        @if ($enseignant->actif)
            La fiche ne pourra plus recevoir de nouvelle affectation ni de nouvelle matière. L'historique est conservé et le compte lié n'est pas désactivé.
            La désactivation est refusée tant qu'une affectation est en cours ou à venir.
        @else
            La fiche pourra de nouveau recevoir des affectations.
        @endif
    </x-ui.confirm-modal>

    <x-ui.confirm-modal name="enseignant-liaison" title="Lier ce compte à la fiche ?" confirm-label="Lier le compte" wire:click="lier">
        @php($compteChoisi = $this->comptesEligibles->firstWhere('id', (int) $user_id))
        @if ($compteChoisi)
            Le compte « {{ $compteChoisi->name }} » ({{ $compteChoisi->email }}) pourra consulter les affectations de {{ $enseignant->prenom }} {{ $enseignant->nom }}.
        @endif
    </x-ui.confirm-modal>

    <x-ui.confirm-modal name="enseignant-deliaison" title="Délier le compte de cette fiche ?" confirm-label="Délier" wire:click="delier">
        Le compte ne pourra plus consulter ces affectations. La fiche, ses affectations et ses matières sont conservées ; le compte n'est ni supprimé ni désactivé.
    </x-ui.confirm-modal>
</div>
