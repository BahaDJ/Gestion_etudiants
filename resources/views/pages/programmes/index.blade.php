<?php

use App\Enums\Niveau;
use App\Enums\StatutProgramme;
use App\Models\Programme;
use App\Services\ProgrammeService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Programmes')] class extends Component {
    use WithPagination;

    #[Url(as: 'niveau')]
    public string $filtreNiveau = '';

    #[Url(as: 'statut')]
    public string $filtreStatut = '';

    public int $perPage = 15;

    /** Autorisation au montage du composant : la page n'est jamais rendue sans le droit « viewAny ». */
    public function mount(): void
    {
        Gate::authorize('viewAny', Programme::class);
    }

    public function updatedFiltreNiveau(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreStatut(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
        $this->resetPage();
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset('filtreNiveau', 'filtreStatut');
        $this->resetPage();
    }

    #[Computed]
    public function programmes(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', Programme::class);

        return app(ProgrammeService::class)->paginer([
            'niveau' => in_array($this->filtreNiveau, Niveau::values(), true) ? $this->filtreNiveau : null,
            'statut' => in_array($this->filtreStatut, StatutProgramme::values(), true) ? $this->filtreStatut : null,
            'per_page' => $this->perPage,
        ], auth()->user());
    }

    #[Computed]
    public function aDesFiltres(): bool
    {
        return $this->filtreNiveau !== '' || $this->filtreStatut !== '';
    }
}; ?>

<div>
    <x-ui.page-header
        title="Programmes"
        description="Catalogue des programmes : unités d'enseignement, matières et règles d'évaluation."
        :breadcrumbs="[['label' => 'Programmes']]"
    />

    <flux:callout class="mb-6" icon="information-circle" variant="secondary">
        <flux:callout.text>
            Les programmes importés des fiches sont au statut « brouillon » : ce ne sont pas des programmes officiels
            tant qu'ils ne sont pas validés.
        </flux:callout.text>
    </flux:callout>

    <div class="app-card">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-[12rem_12rem_auto_auto]">
            <flux:select wire:model.live="filtreNiveau" aria-label="Filtrer par niveau">
                <flux:select.option value="">Tous les niveaux</flux:select.option>
                @foreach (\App\Enums\Niveau::cases() as $niveau)
                    <flux:select.option :value="$niveau->value" wire:key="niv-{{ $niveau->value }}">{{ $niveau->value }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="filtreStatut" aria-label="Filtrer par statut">
                <flux:select.option value="">Tous les statuts</flux:select.option>
                @foreach (StatutProgramme::cases() as $statut)
                    <flux:select.option :value="$statut->value" wire:key="statut-{{ $statut->value }}">{{ $statut->libelle() }}</flux:select.option>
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

        <div wire:loading.class="opacity-60" wire:target="filtreNiveau,filtreStatut,perPage,gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->programmes->isEmpty())
                <x-ui.empty-state icon="academic-cap" title="Aucun programme" :description="$this->aDesFiltres ? 'Aucun programme ne correspond à ces filtres.' : 'Aucun programme n\'est enregistré.'">
                    @if ($this->aDesFiltres)
                        <flux:button size="sm" wire:click="reinitialiserFiltres">Réinitialiser les filtres</flux:button>
                    @endif
                </x-ui.empty-state>
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Niveau</flux:table.column>
                            <flux:table.column>Spécialité</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">Année universitaire</flux:table.column>
                            <flux:table.column>Statut</flux:table.column>
                            <flux:table.column align="end" class="hidden sm:table-cell">Unités</flux:table.column>
                            <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->programmes as $programme)
                                <flux:table.row :key="$programme->id">
                                    <flux:table.cell variant="strong">
                                        <flux:link :href="route('programmes.show', $programme)" wire:navigate>{{ $programme->niveau->value }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $programme->specialite?->intitule ?? '—' }}</flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">{{ $programme->anneeUniversitaire?->libelle ?? '—' }}</flux:table.cell>
                                    <flux:table.cell><x-ui.badge-programme :statut="$programme->statut" /></flux:table.cell>
                                    <flux:table.cell class="hidden tabular sm:table-cell" align="end">{{ $programme->unites_count }}</flux:table.cell>
                                    <flux:table.cell align="end">
                                        <flux:button size="sm" variant="ghost" icon-trailing="arrow-right" :href="route('programmes.show', $programme)" wire:navigate>Détails</flux:button>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->programmes" class="app-card-footer" />
            @endif
        </div>
    </div>
</div>
