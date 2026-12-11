<?php

use App\Exceptions\EtudiantNonSupprimableException;
use App\Http\Requests\IndexEtudiantRequest;
use App\Http\Requests\StoreEtudiantRequest;
use App\Http\Requests\UpdateEtudiantRequest;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Services\EtudiantService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Étudiants')] class extends Component {
    use WithPagination;

    private const CHAMPS = ['nom', 'prenom', 'email', 'classe_id'];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'classe')]
    public string $filtreClasse = '';

    #[Url(as: 'sans-note')]
    public bool $sansNote = false;

    #[Url]
    public string $sortBy = 'nom';

    #[Url]
    public string $sortDir = 'asc';

    public int $perPage = 15;

    // Formulaire (les noms des propriétés sont ceux des champs de l'API).
    public ?int $editionId = null;
    public string $nom = '';
    public string $prenom = '';
    public string $email = '';
    public string $classe_id = '';

    public ?int $suppressionId = null;

    /** Autorisation au montage du composant : la page n'est jamais rendue sans le droit « viewAny ». */
    public function mount(): void
    {
        Gate::authorize('viewAny', Etudiant::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreClasse(): void
    {
        $this->resetPage();
    }

    public function updatedSansNote(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
        $this->resetPage();
    }

    public function trier(string $champ): void
    {
        if (! in_array($champ, IndexEtudiantRequest::TRIS_AUTORISES, true)) {
            return;
        }

        $this->sortDir = $this->sortBy === $champ && $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $champ;
        $this->resetPage();
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset('search', 'filtreClasse', 'sansNote');
        $this->resetPage();
    }

    #[Computed]
    public function etudiants(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', Etudiant::class);

        return app(EtudiantService::class)->paginer([
            'search' => $this->search,
            'classe_id' => $this->filtreClasse,
            'sans_note' => $this->sansNote,
            'sort_by' => $this->sortBy,
            'sort_dir' => $this->sortDir,
            'per_page' => $this->perPage,
        ]);
    }

    #[Computed]
    public function classes(): Collection
    {
        return Classe::query()->orderBy('code')->get();
    }

    #[Computed]
    public function aDesFiltres(): bool
    {
        return $this->search !== '' || $this->filtreClasse !== '' || $this->sansNote;
    }

    public function ouvrirCreation(): void
    {
        Gate::authorize('create', Etudiant::class);

        $this->reset('editionId', 'nom', 'prenom', 'email', 'classe_id');
        $this->resetValidation();
        Flux::modal('etudiant-form')->show();
    }

    public function ouvrirEdition(int $id): void
    {
        $etudiant = Etudiant::query()->findOrFail($id);
        Gate::authorize('update', $etudiant);

        $this->resetValidation();
        $this->editionId = $etudiant->id;
        $this->nom = $etudiant->nom;
        $this->prenom = $etudiant->prenom;
        $this->email = $etudiant->email;
        $this->classe_id = (string) $etudiant->classe_id;
        Flux::modal('etudiant-form')->show();
    }

    public function enregistrer(): void
    {
        $this->email = mb_strtolower(trim($this->email));

        if ($this->editionId === null) {
            Gate::authorize('create', Etudiant::class);
            $requete = ReglesFormulaire::pour(StoreEtudiantRequest::class);
            $etudiant = null;
        } else {
            $etudiant = Etudiant::query()->findOrFail($this->editionId);
            Gate::authorize('update', $etudiant);
            $requete = ReglesFormulaire::pour(UpdateEtudiantRequest::class, ['etudiant' => $etudiant], 'PUT');
        }

        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, self::CHAMPS),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        $service = app(EtudiantService::class);

        if ($etudiant === null) {
            // Le compte de connexion est provisionné avec la fiche ; le bilan reflète l'envoi réel de l'invitation.
            $bilan = app(App\Services\ProvisionnementCompteService::class)->bilanCreation($service->creer($donnees), 'Fiche étudiant');
        } else {
            $service->modifier($etudiant, $donnees);
            $bilan = ['variant' => 'success', 'text' => 'Étudiant modifié.'];
        }

        Flux::modal('etudiant-form')->close();
        Flux::toast(variant: $bilan['variant'], text: $bilan['text']);
    }

    public function demanderSuppression(int $id): void
    {
        Gate::authorize('delete', Etudiant::query()->findOrFail($id));

        $this->suppressionId = $id;
        Flux::modal('etudiant-suppression')->show();
    }

    #[Computed]
    public function etudiantASupprimer(): ?Etudiant
    {
        return $this->suppressionId === null ? null : Etudiant::query()->find($this->suppressionId);
    }

    public function supprimer(): void
    {
        $etudiant = Etudiant::query()->find($this->suppressionId);
        $this->suppressionId = null;
        Flux::modal('etudiant-suppression')->close();

        if ($etudiant === null) {
            Flux::toast(variant: 'warning', text: 'Cet étudiant a déjà été supprimé.');

            return;
        }

        Gate::authorize('delete', $etudiant);

        try {
            app(EtudiantService::class)->supprimer($etudiant);
        } catch (EtudiantNonSupprimableException $e) {
            Flux::toast(variant: 'danger', heading: 'Suppression impossible', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: 'Étudiant supprimé.');
    }
}; ?>

<div>
    <x-ui.page-header
        title="Étudiants"
        description="Consultez, recherchez et gérez les étudiants et leur classe."
        :breadcrumbs="[['label' => 'Étudiants']]"
    >
        <x-slot:actions>
            <flux:button variant="primary" icon="user-plus" wire:click="ouvrirCreation">Nouvel étudiant</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="app-card">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-[1fr_16rem_auto_auto_auto]">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher un nom, un prénom ou un e-mail" clearable aria-label="Rechercher un étudiant" />

            <flux:select wire:model.live="filtreClasse" aria-label="Filtrer par classe">
                <flux:select.option value="">Toutes les classes</flux:select.option>
                @foreach ($this->classes as $classe)
                    <flux:select.option :value="$classe->id" wire:key="filtre-classe-{{ $classe->id }}">{{ $classe->code }} · {{ $classe->nom }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:checkbox wire:model.live="sansNote" label="Sans aucune note" class="self-center" />

            <flux:select wire:model.live="perPage" aria-label="Lignes par page" class="sm:max-w-32">
                @foreach ([10, 15, 25, 50] as $taille)
                    <flux:select.option :value="$taille">{{ $taille }} / page</flux:select.option>
                @endforeach
            </flux:select>

            @if ($this->aDesFiltres)
                <flux:button variant="ghost" icon="x-mark" wire:click="reinitialiserFiltres">Réinitialiser</flux:button>
            @endif
        </div>

        <div wire:loading.class="opacity-60" wire:target="search,filtreClasse,sansNote,perPage,trier,gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->etudiants->isEmpty())
                @if ($this->aDesFiltres)
                    <x-ui.empty-state icon="magnifying-glass" title="Aucun résultat" description="Aucun étudiant ne correspond à votre recherche ou à vos filtres.">
                        <flux:button size="sm" wire:click="reinitialiserFiltres">Réinitialiser les filtres</flux:button>
                    </x-ui.empty-state>
                @else
                    <x-ui.empty-state icon="users" title="Aucun étudiant" description="Aucun étudiant n'est encore enregistré.">
                        <flux:button size="sm" variant="primary" icon="user-plus" wire:click="ouvrirCreation">Ajouter le premier étudiant</flux:button>
                    </x-ui.empty-state>
                @endif
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column sortable :sorted="$sortBy === 'nom'" :direction="$sortDir" wire:click="trier('nom')">Nom</flux:table.column>
                            <flux:table.column sortable :sorted="$sortBy === 'prenom'" :direction="$sortDir" wire:click="trier('prenom')">Prénom</flux:table.column>
                            <flux:table.column class="hidden md:table-cell" sortable :sorted="$sortBy === 'email'" :direction="$sortDir" wire:click="trier('email')">E-mail</flux:table.column>
                            <flux:table.column>Classe</flux:table.column>
                            <flux:table.column class="hidden sm:table-cell" align="end">Notes</flux:table.column>
                            <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->etudiants as $etudiant)
                                <flux:table.row :key="$etudiant->id">
                                    <flux:table.cell variant="strong">
                                        <flux:link :href="route('etudiants.show', $etudiant)" wire:navigate>{{ $etudiant->nom }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $etudiant->prenom }}</flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">{{ $etudiant->email }}</flux:table.cell>
                                    <flux:table.cell>
                                        <flux:badge size="sm" color="zinc">{{ $etudiant->classe?->code ?? '—' }}</flux:badge>
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden tabular sm:table-cell" align="end">{{ $etudiant->notes_count }}</flux:table.cell>
                                    <flux:table.cell align="end">
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom" aria-label="Actions pour {{ $etudiant->prenom }} {{ $etudiant->nom }}" />
                                            <flux:menu>
                                                <flux:menu.item icon="eye" :href="route('etudiants.show', $etudiant)" wire:navigate>Voir le profil</flux:menu.item>
                                                <flux:menu.item icon="pencil-square" wire:click="ouvrirEdition({{ $etudiant->id }})">Modifier</flux:menu.item>
                                                <flux:menu.separator />
                                                <flux:menu.item icon="trash" variant="danger" wire:click="demanderSuppression({{ $etudiant->id }})">Supprimer</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->etudiants" class="app-card-footer" />
            @endif
        </div>
    </div>

    <flux:modal name="etudiant-form" class="w-full md:w-lg">
        <form wire:submit="enregistrer" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editionId === null ? 'Nouvel étudiant' : 'Modifier l\'étudiant' }}</flux:heading>
                <flux:subheading>Tous les champs sont obligatoires.@if ($editionId === null) Le compte de connexion est créé avec la fiche : l'étudiant reçoit à cette adresse une invitation pour choisir son mot de passe.@endif</flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="nom" label="Nom" required autocomplete="off" />
                <flux:input wire:model="prenom" label="Prénom" required autocomplete="off" />
            </div>

            <flux:input wire:model="email" type="email" label="Adresse e-mail" required autocomplete="off" />

            <flux:select wire:model="classe_id" label="Classe" required>
                <flux:select.option value="">Choisir une classe</flux:select.option>
                @foreach ($this->classes as $classe)
                    @if ($classe->actif || (string) $classe->id === $classe_id)
                        <flux:select.option :value="$classe->id" wire:key="form-classe-{{ $classe->id }}">{{ $classe->code }} · {{ $classe->nom }}@if (! $classe->actif) (inactive)@endif</flux:select.option>
                    @endif
                @endforeach
            </flux:select>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="enregistrer">
                    <span wire:loading.remove wire:target="enregistrer">Enregistrer</span>
                    <span wire:loading wire:target="enregistrer">Enregistrement…</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-modal name="etudiant-suppression" title="Supprimer cet étudiant ?" wire:click="supprimer">
        @if ($this->etudiantASupprimer)
            {{ $this->etudiantASupprimer->prenom }} {{ $this->etudiantASupprimer->nom }} sera supprimé définitivement.
            La suppression est refusée si l'étudiant possède des notes.
        @endif
    </x-ui.confirm-modal>
</div>
