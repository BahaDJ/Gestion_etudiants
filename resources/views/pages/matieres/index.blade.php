<?php

use App\Exceptions\MatiereNonSupprimableException;
use App\Http\Requests\IndexMatiereRequest;
use App\Http\Requests\StoreMatiereRequest;
use App\Http\Requests\UpdateMatiereRequest;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Services\MatiereService;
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

new #[Title('Matières')] class extends Component {
    use WithPagination;

    private const CHAMPS = ['intitule', 'coefficient', 'enseignant_id'];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'enseignant')]
    public string $filtreEnseignant = '';

    #[Url]
    public string $sortBy = 'intitule';

    #[Url]
    public string $sortDir = 'asc';

    public int $perPage = 15;

    public ?int $editionId = null;
    public string $intitule = '';
    public string $coefficient = '';
    public string $enseignant_id = '';

    public ?int $suppressionId = null;

    /** Autorisation au montage du composant : la page n'est jamais rendue sans le droit « viewAny ». */
    public function mount(): void
    {
        Gate::authorize('viewAny', Matiere::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreEnseignant(): void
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
        if (! in_array($champ, IndexMatiereRequest::TRIS_AUTORISES, true)) {
            return;
        }

        $this->sortDir = $this->sortBy === $champ && $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $champ;
        $this->resetPage();
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset('search', 'filtreEnseignant');
        $this->resetPage();
    }

    #[Computed]
    public function matieres(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', Matiere::class);

        return app(MatiereService::class)->paginer([
            'search' => $this->search,
            'enseignant_id' => $this->filtreEnseignant,
            'sort_by' => $this->sortBy,
            'sort_dir' => $this->sortDir,
            'per_page' => $this->perPage,
        ]);
    }

    #[Computed]
    public function enseignants(): Collection
    {
        return Enseignant::query()->orderBy('nom')->orderBy('prenom')->get();
    }

    #[Computed]
    public function aDesFiltres(): bool
    {
        return $this->search !== '' || $this->filtreEnseignant !== '';
    }

    public function ouvrirCreation(): void
    {
        Gate::authorize('create', Matiere::class);

        $this->reset('editionId', 'intitule', 'coefficient', 'enseignant_id');
        $this->resetValidation();
        Flux::modal('matiere-form')->show();
    }

    public function ouvrirEdition(int $id): void
    {
        $matiere = Matiere::query()->findOrFail($id);
        Gate::authorize('update', $matiere);

        $this->resetValidation();
        $this->editionId = $matiere->id;
        $this->intitule = $matiere->intitule;
        $this->coefficient = $matiere->coefficient === null ? '' : rtrim(rtrim((string) $matiere->coefficient, '0'), '.');
        $this->enseignant_id = $matiere->enseignant_id === null ? '' : (string) $matiere->enseignant_id;
        Flux::modal('matiere-form')->show();
    }

    public function enregistrer(): void
    {
        // Même normalisation que StoreMatiereRequest : espaces réduits, intitulé trimé.
        $this->intitule = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->intitule) ?? '');

        if ($this->editionId === null) {
            Gate::authorize('create', Matiere::class);
            $requete = ReglesFormulaire::pour(StoreMatiereRequest::class);
            $matiere = null;
        } else {
            $matiere = Matiere::query()->findOrFail($this->editionId);
            Gate::authorize('update', $matiere);
            $requete = ReglesFormulaire::pour(UpdateMatiereRequest::class, ['matiere' => $matiere], 'PUT');
        }

        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, self::CHAMPS),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        $service = app(MatiereService::class);

        if ($matiere === null) {
            $service->creer($donnees);
            $message = 'Matière créée.';
        } else {
            $service->modifier($matiere, $donnees);
            $message = 'Matière modifiée.';
        }

        Flux::modal('matiere-form')->close();
        Flux::toast(variant: 'success', text: $message);
    }

    public function demanderSuppression(int $id): void
    {
        Gate::authorize('delete', Matiere::query()->findOrFail($id));

        $this->suppressionId = $id;
        Flux::modal('matiere-suppression')->show();
    }

    #[Computed]
    public function matiereASupprimer(): ?Matiere
    {
        return $this->suppressionId === null ? null : Matiere::query()->find($this->suppressionId);
    }

    public function supprimer(): void
    {
        $matiere = Matiere::query()->find($this->suppressionId);
        $this->suppressionId = null;
        Flux::modal('matiere-suppression')->close();

        if ($matiere === null) {
            Flux::toast(variant: 'warning', text: 'Cette matière a déjà été supprimée.');

            return;
        }

        Gate::authorize('delete', $matiere);

        try {
            app(MatiereService::class)->supprimer($matiere);
        } catch (MatiereNonSupprimableException $e) {
            Flux::toast(variant: 'danger', heading: 'Suppression impossible', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: 'Matière supprimée.');
    }
}; ?>

<div>
    <x-ui.page-header
        title="Matières"
        description="Matières, coefficients et enseignants responsables."
        :breadcrumbs="[['label' => 'Matières']]"
    >
        <x-slot:actions>
            @can('create', App\Models\Matiere::class)
                <flux:button variant="primary" icon="plus" wire:click="ouvrirCreation">Nouvelle matière</flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="app-card">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-[1fr_16rem_auto_auto]">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher une matière" clearable aria-label="Rechercher une matière" />

            <flux:select wire:model.live="filtreEnseignant" aria-label="Filtrer par enseignant">
                <flux:select.option value="">Tous les enseignants</flux:select.option>
                @foreach ($this->enseignants as $enseignant)
                    <flux:select.option :value="$enseignant->id" wire:key="filtre-ens-{{ $enseignant->id }}">{{ $enseignant->nom }} {{ $enseignant->prenom }}</flux:select.option>
                @endforeach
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

        <div wire:loading.class="opacity-60" wire:target="search,filtreEnseignant,perPage,trier,gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->matieres->isEmpty())
                @if ($this->aDesFiltres)
                    <x-ui.empty-state icon="magnifying-glass" title="Aucun résultat" description="Aucune matière ne correspond à votre recherche.">
                        <flux:button size="sm" wire:click="reinitialiserFiltres">Réinitialiser les filtres</flux:button>
                    </x-ui.empty-state>
                @else
                    <x-ui.empty-state icon="book-open" title="Aucune matière" description="Aucune matière n'est encore enregistrée.">
                        @can('create', App\Models\Matiere::class)
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="ouvrirCreation">Ajouter la première matière</flux:button>
                        @endcan
                    </x-ui.empty-state>
                @endif
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column sortable :sorted="$sortBy === 'intitule'" :direction="$sortDir" wire:click="trier('intitule')">Intitulé</flux:table.column>
                            <flux:table.column align="end" sortable :sorted="$sortBy === 'coefficient'" :direction="$sortDir" wire:click="trier('coefficient')">Coefficient</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">Enseignant</flux:table.column>
                            <flux:table.column class="hidden sm:table-cell" align="end">Notes</flux:table.column>
                            <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->matieres as $matiere)
                                <flux:table.row :key="$matiere->id">
                                    <flux:table.cell variant="strong">
                                        <flux:link :href="route('matieres.show', $matiere)" wire:navigate>{{ $matiere->intitule }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell align="end" class="tabular">
                                        @if ($matiere->coefficient === null)
                                            <flux:badge size="sm" color="zinc">Non défini</flux:badge>
                                        @else
                                            {{ number_format((float) $matiere->coefficient, 2, ',', ' ') }}
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">
                                        {{ $matiere->enseignant ? $matiere->enseignant->nom.' '.$matiere->enseignant->prenom : '—' }}
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden tabular sm:table-cell" align="end">{{ $matiere->notes_count }}</flux:table.cell>
                                    <flux:table.cell align="end">
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom" aria-label="Actions pour {{ $matiere->intitule }}" />
                                            <flux:menu>
                                                <flux:menu.item icon="eye" :href="route('matieres.show', $matiere)" wire:navigate>Voir le détail</flux:menu.item>
                                                @can('update', $matiere)
                                                    <flux:menu.item icon="pencil-square" wire:click="ouvrirEdition({{ $matiere->id }})">Modifier</flux:menu.item>
                                                @endcan
                                                <flux:menu.separator />
                                                @can('delete', $matiere)
                                                    <flux:menu.item icon="trash" variant="danger" wire:click="demanderSuppression({{ $matiere->id }})">Supprimer</flux:menu.item>
                                                @endcan
                                            </flux:menu>
                                        </flux:dropdown>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->matieres" class="app-card-footer" />
            @endif
        </div>
    </div>

    <flux:modal name="matiere-form" class="w-full md:w-lg">
        <form wire:submit="enregistrer" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editionId === null ? 'Nouvelle matière' : 'Modifier la matière' }}</flux:heading>
                <flux:subheading>Tous les champs sont obligatoires.</flux:subheading>
            </div>

            <flux:input wire:model="intitule" label="Intitulé" required autocomplete="off" />

            <flux:input wire:model="coefficient" type="number" step="0.01" min="0.01" max="99.99" inputmode="decimal" label="Coefficient" description="Strictement positif, deux décimales au plus." required />

            <flux:select wire:model="enseignant_id" label="Enseignant responsable" required>
                <flux:select.option value="">Choisir un enseignant</flux:select.option>
                @foreach ($this->enseignants as $enseignant)
                    @if ($enseignant->actif || (string) $enseignant->id === $enseignant_id)
                        <flux:select.option :value="$enseignant->id" wire:key="form-ens-{{ $enseignant->id }}">{{ $enseignant->nom }} {{ $enseignant->prenom }}@if (! $enseignant->actif) (inactif)@endif</flux:select.option>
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

    <x-ui.confirm-modal name="matiere-suppression" title="Supprimer cette matière ?" wire:click="supprimer">
        @if ($this->matiereASupprimer)
            La matière « {{ $this->matiereASupprimer->intitule }} » sera supprimée définitivement.
            La suppression est refusée si des notes y sont rattachées.
        @endif
    </x-ui.confirm-modal>
</div>
