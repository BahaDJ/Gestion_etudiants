<?php

use App\Enums\Role;
use App\Http\Requests\StoreUtilisateurRequest;
use App\Models\User;
use App\Services\UtilisateurService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Utilisateurs')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'role')]
    public string $filtreRole = '';

    #[Url(as: 'statut')]
    public string $filtreStatut = '';

    // Formulaire de création (noms identiques aux champs de StoreUtilisateurRequest).
    public string $name = '';
    public string $email = '';

    /** @var list<string> */
    public array $roles = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreRole(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreStatut(): void
    {
        $this->resetPage();
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset('search', 'filtreRole', 'filtreStatut');
        $this->resetPage();
    }

    #[Computed]
    public function utilisateurs(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', User::class);

        return app(UtilisateurService::class)->paginer([
            'search' => mb_substr($this->search, 0, 100),
            'role' => $this->filtreRole,
            'statut' => $this->filtreStatut,
            'per_page' => 15,
        ]);
    }

    /**
     * Rôles que le compte connecté peut attribuer (affichage seulement : chaque rôle est revérifié à l'envoi).
     *
     * @return list<Role>
     */
    #[Computed]
    public function rolesAttribuables(): array
    {
        return array_values(array_filter(Role::cases(), fn (Role $r): bool => auth()->user()->aPermission($r->permissionPourAttribuer())));
    }

    #[Computed]
    public function aDesFiltres(): bool
    {
        return $this->search !== '' || $this->filtreRole !== '' || $this->filtreStatut !== '';
    }

    public function ouvrirCreation(): void
    {
        Gate::authorize('create', User::class);

        $this->reset('name', 'email', 'roles');
        $this->resetValidation();
        Flux::modal('utilisateur-form')->show();
    }

    public function creer(): void
    {
        Gate::authorize('create', User::class);

        $this->email = mb_strtolower(trim($this->email));
        $requete = ReglesFormulaire::pour(StoreUtilisateurRequest::class);
        /** @var array{name: string, email: string, roles?: list<string>} $donnees */
        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, ['name', 'email', 'roles', 'roles.*']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        $roles = array_map(fn (string $code): Role => Role::from($code), $donnees['roles'] ?? []);

        foreach ($roles as $role) {
            Gate::authorize('attribuerRole', [new User, $role]);
        }

        $user = app(UtilisateurService::class)->creer(['name' => $donnees['name'], 'email' => $donnees['email']], $roles);

        Flux::modal('utilisateur-form')->close();
        Flux::toast(variant: 'success', text: 'Compte créé. Un lien de définition du mot de passe a été envoyé.');
        $this->redirectRoute('utilisateurs.show', $user, navigate: true);
    }
}; ?>

<div>
    <x-ui.page-header
        title="Utilisateurs"
        description="Comptes, rôles cumulables et statut. Un compte = une identité ; les rôles définissent ses responsabilités."
        :breadcrumbs="[['label' => 'Utilisateurs']]"
    >
        <x-slot:actions>
            @can('create', App\Models\User::class)
                <flux:button variant="primary" icon="user-plus" wire:click="ouvrirCreation">Nouveau compte</flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="app-card">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-[1fr_16rem_12rem_auto]">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher un nom ou un e-mail" clearable aria-label="Rechercher un compte" />

            <flux:select wire:model.live="filtreRole" aria-label="Filtrer par rôle">
                <flux:select.option value="">Tous les rôles</flux:select.option>
                @foreach (Role::cases() as $role)
                    <flux:select.option :value="$role->value">{{ $role->libelle() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="filtreStatut" aria-label="Filtrer par statut">
                <flux:select.option value="">Tous les statuts</flux:select.option>
                <flux:select.option value="actif">Actifs</flux:select.option>
                <flux:select.option value="inactif">Désactivés</flux:select.option>
            </flux:select>

            @if ($this->aDesFiltres)
                <flux:button variant="ghost" icon="x-mark" wire:click="reinitialiserFiltres">Réinitialiser</flux:button>
            @endif
        </div>

        <div wire:loading.class="opacity-60" wire:target="search,filtreRole,filtreStatut,gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->utilisateurs->isEmpty())
                <x-ui.empty-state icon="magnifying-glass" title="Aucun compte" description="Aucun compte ne correspond à votre recherche ou à vos filtres." />
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Nom</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">E-mail</flux:table.column>
                            <flux:table.column>Rôles</flux:table.column>
                            <flux:table.column>Statut</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->utilisateurs as $utilisateur)
                                <flux:table.row :key="$utilisateur->id">
                                    <flux:table.cell variant="strong">
                                        <flux:link :href="route('utilisateurs.show', $utilisateur)" wire:navigate>{{ $utilisateur->name }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">{{ $utilisateur->email }}</flux:table.cell>
                                    <flux:table.cell>
                                        <div class="flex flex-wrap gap-1">
                                            @forelse ($utilisateur->roles() as $role)
                                                <x-ui.badge-role :role="$role" />
                                            @empty
                                                <span class="text-sm text-zinc-400">Aucun rôle</span>
                                            @endforelse
                                        </div>
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        <flux:badge size="sm" :color="$utilisateur->actif ? 'green' : 'zinc'">{{ $utilisateur->actif ? 'Actif' : 'Désactivé' }}</flux:badge>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->utilisateurs" class="app-card-footer" />
            @endif
        </div>
    </div>

    <flux:modal name="utilisateur-form" class="w-full md:w-lg">
        <form wire:submit="creer" class="space-y-6">
            <div>
                <flux:heading size="lg">Nouveau compte</flux:heading>
                <flux:subheading>Aucun mot de passe n'est saisi ici : le titulaire reçoit un lien pour définir le sien.</flux:subheading>
            </div>

            <flux:input wire:model="name" label="Nom" required autocomplete="off" />
            <flux:input wire:model="email" type="email" label="Adresse e-mail" required autocomplete="off" />

            <flux:checkbox.group wire:model="roles" label="Rôles">
                @foreach ($this->rolesAttribuables as $role)
                    <flux:checkbox :value="$role->value" :label="$role->libelle()" :description="$role->description()" />
                @endforeach
            </flux:checkbox.group>
            <flux:error name="roles.*" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="creer">Créer le compte</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
