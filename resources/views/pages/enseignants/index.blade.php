<?php

use App\Http\Requests\StoreEnseignantRequest;
use App\Models\Enseignant;
use App\Services\EnseignantService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Enseignants')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'statut')]
    public string $filtreStatut = 'actifs';

    #[Url(as: 'compte')]
    public string $filtreCompte = '';

    public int $perPage = 15;

    public string $nom = '';
    public string $prenom = '';
    public string $email = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Enseignant::class);
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['search', 'filtreStatut', 'filtreCompte', 'perPage'], true)) {
            $this->perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
            $this->resetPage();
        }
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset('search', 'filtreStatut', 'filtreCompte');
        $this->resetPage();
    }

    #[Computed]
    public function enseignants(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', Enseignant::class);

        return app(EnseignantService::class)->paginer([
            'search' => $this->search,
            'statut' => in_array($this->filtreStatut, ['actifs', 'inactifs'], true) ? $this->filtreStatut : null,
            'compte' => in_array($this->filtreCompte, ['lie', 'non_lie'], true) ? $this->filtreCompte : null,
            'per_page' => $this->perPage,
        ]);
    }

    #[Computed]
    public function aDesFiltres(): bool
    {
        return $this->search !== '' || $this->filtreStatut !== 'actifs' || $this->filtreCompte !== '';
    }

    public function ouvrirCreation(): void
    {
        Gate::authorize('create', Enseignant::class);

        $this->reset('nom', 'prenom', 'email');
        $this->resetValidation();
        Flux::modal('enseignant-form')->show();
    }

    public function creer(): void
    {
        Gate::authorize('create', Enseignant::class);

        // Même normalisation que StoreEnseignantRequest.
        $this->nom = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->nom) ?? '');
        $this->prenom = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->prenom) ?? '');
        $this->email = mb_strtolower(trim($this->email));
        $requete = ReglesFormulaire::pour(StoreEnseignantRequest::class);
        /** @var array{nom: string, prenom: string, email: string} $donnees */
        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, ['nom', 'prenom', 'email']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        $enseignant = app(EnseignantService::class)->creer($donnees);
        // Le compte de connexion est provisionné avec la fiche ; le bilan reflète l'envoi réel de l'invitation.
        $bilan = app(App\Services\ProvisionnementCompteService::class)->bilanCreation($enseignant, 'Fiche enseignant');

        Flux::modal('enseignant-form')->close();
        Flux::toast(variant: $bilan['variant'], text: $bilan['text']);
        $this->redirectRoute('enseignants.show', $enseignant, navigate: true);
    }
}; ?>

<div>
    <x-ui.page-header
        title="Enseignants"
        description="Fiches enseignants, compte de connexion lié et affectations en cours."
        :breadcrumbs="[['label' => 'Enseignants']]"
    >
        <x-slot:actions>
            @can('create', App\Models\Enseignant::class)
                <flux:button variant="primary" icon="plus" wire:click="ouvrirCreation">Nouvel enseignant</flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="app-card">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-[1fr_11rem_13rem_auto_auto]">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher par nom ou e-mail" clearable aria-label="Rechercher un enseignant" />

            <flux:select wire:model.live="filtreStatut" aria-label="Filtrer par statut">
                <flux:select.option value="actifs">Actifs</flux:select.option>
                <flux:select.option value="inactifs">Inactifs</flux:select.option>
                <flux:select.option value="tous">Tous</flux:select.option>
            </flux:select>

            <flux:select wire:model.live="filtreCompte" aria-label="Filtrer par compte de connexion">
                <flux:select.option value="">Avec ou sans compte</flux:select.option>
                <flux:select.option value="lie">Compte lié</flux:select.option>
                <flux:select.option value="non_lie">Sans compte</flux:select.option>
            </flux:select>

            <flux:select wire:model.live="perPage" aria-label="Lignes par page" class="sm:max-w-32">
                @foreach ([10, 15, 25, 50] as $taille)
                    <flux:select.option :value="$taille">{{ $taille }} / page</flux:select.option>
                @endforeach
            </flux:select>

            @if ($this->aDesFiltres)
                <flux:button variant="ghost" icon="x-mark" wire:click="reinitialiserFiltres">Réinitialiser</flux:button>
            @endif
        </div>

        <div wire:loading.class="opacity-60" wire:target="search,filtreStatut,filtreCompte,perPage,gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->enseignants->isEmpty())
                @if ($this->aDesFiltres)
                    <x-ui.empty-state icon="magnifying-glass" title="Aucun résultat" description="Aucun enseignant ne correspond à ces critères.">
                        <flux:button size="sm" wire:click="reinitialiserFiltres">Réinitialiser les filtres</flux:button>
                    </x-ui.empty-state>
                @else
                    <x-ui.empty-state icon="user-circle" title="Aucun enseignant" description="Aucune fiche enseignant active n'est enregistrée.">
                        @can('create', App\Models\Enseignant::class)
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="ouvrirCreation">Créer la première fiche</flux:button>
                        @endcan
                    </x-ui.empty-state>
                @endif
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Enseignant</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">E-mail</flux:table.column>
                            <flux:table.column class="hidden sm:table-cell">Compte</flux:table.column>
                            <flux:table.column align="end">Affectations en cours</flux:table.column>
                            <flux:table.column class="hidden lg:table-cell" align="end">Matières responsables</flux:table.column>
                            <flux:table.column>Statut</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->enseignants as $enseignant)
                                <flux:table.row :key="$enseignant->id">
                                    <flux:table.cell variant="strong">
                                        <flux:link :href="route('enseignants.show', $enseignant)" wire:navigate>{{ $enseignant->nom }} {{ $enseignant->prenom }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">{{ $enseignant->email }}</flux:table.cell>
                                    <flux:table.cell class="hidden sm:table-cell">
                                        @if ($enseignant->user_id)
                                            <flux:badge size="sm" color="blue" icon="link">Lié</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="zinc">Sans compte</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell align="end" class="tabular">{{ $enseignant->affectations_en_cours_count }}</flux:table.cell>
                                    <flux:table.cell class="hidden tabular lg:table-cell" align="end">{{ $enseignant->matieres_count }}</flux:table.cell>
                                    <flux:table.cell>
                                        @if ($enseignant->actif)
                                            <flux:badge size="sm" color="green">Actif</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="zinc">Inactif</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->enseignants" class="app-card-footer" />
            @endif
        </div>
    </div>

    <flux:modal name="enseignant-form" class="w-full md:w-lg">
        <form wire:submit="creer" class="space-y-6">
            <div>
                <flux:heading size="lg">Nouvel enseignant</flux:heading>
                <flux:subheading>Le compte de connexion est créé avec la fiche : l'enseignant reçoit à cette adresse une invitation pour choisir son mot de passe.</flux:subheading>
            </div>

            <flux:input wire:model="nom" label="Nom" required maxlength="100" autocomplete="off" />
            <flux:input wire:model="prenom" label="Prénom" required maxlength="100" autocomplete="off" />
            <flux:input wire:model="email" type="email" label="Adresse e-mail" description="Contact de la fiche, distinct de l'e-mail de connexion d'un compte lié." required maxlength="255" autocomplete="off" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="creer">
                    <span wire:loading.remove wire:target="creer">Créer</span>
                    <span wire:loading wire:target="creer">Création…</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
