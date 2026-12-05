<?php

use App\Enums\Niveau;
use App\Enums\StatutProgramme;
use App\Models\AnneeUniversitaire;
use App\Models\Programme;
use App\Models\Specialite;
use App\Services\EditionProgrammeService;
use App\Services\ProgrammeService;
use Flux\Flux;
use Illuminate\Support\Collection;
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

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'annee')]
    public string $filtreAnnee = '';

    /** @var array{niveau: string, specialite_id: string, annee_universitaire_id: string} */
    public array $nouveau = ['niveau' => '', 'specialite_id' => '', 'annee_universitaire_id' => ''];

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

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreAnnee(): void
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
        $this->reset('filtreNiveau', 'filtreStatut', 'search', 'filtreAnnee');
        $this->resetPage();
    }

    #[Computed]
    public function programmes(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', Programme::class);

        return app(ProgrammeService::class)->paginer([
            'niveau' => in_array($this->filtreNiveau, Niveau::values(), true) ? $this->filtreNiveau : null,
            'statut' => in_array($this->filtreStatut, StatutProgramme::values(), true) ? $this->filtreStatut : null,
            'annee_universitaire_id' => ctype_digit($this->filtreAnnee) ? $this->filtreAnnee : null,
            'search' => mb_substr(trim($this->search), 0, 100),
            'per_page' => $this->perPage,
        ], auth()->user());
    }

    #[Computed]
    public function aDesFiltres(): bool
    {
        return $this->filtreNiveau !== '' || $this->filtreStatut !== '' || $this->search !== '' || $this->filtreAnnee !== '';
    }

    /**
     * @return Collection<int, AnneeUniversitaire>
     */
    #[Computed]
    public function annees(): Collection
    {
        return AnneeUniversitaire::query()->orderByDesc('date_debut')->get(['id', 'libelle', 'actif']);
    }

    /**
     * @return Collection<int, Specialite>
     */
    #[Computed]
    public function specialites(): Collection
    {
        return Specialite::query()->where('actif', true)->orderBy('intitule')->get(['id', 'intitule']);
    }

    public function ouvrirCreation(): void
    {
        Gate::authorize('create', Programme::class);

        $this->nouveau = ['niveau' => Niveau::L1->value, 'specialite_id' => '', 'annee_universitaire_id' => ''];
        $this->resetValidation();
        Flux::modal('programme-creation')->show();
    }

    public function creer(): void
    {
        Gate::authorize('create', Programme::class);

        try {
            $programme = app(EditionProgrammeService::class)->creer([
                'niveau' => $this->nouveau['niveau'],
                'specialite_id' => $this->nouveau['specialite_id'] === '' ? null : $this->nouveau['specialite_id'],
                'annee_universitaire_id' => $this->nouveau['annee_universitaire_id'] === '' ? null : $this->nouveau['annee_universitaire_id'],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["nouveau.{$k}" => $m])->all());
        }

        Flux::modal('programme-creation')->close();
        Flux::toast(variant: 'success', text: 'Brouillon créé.');
        $this->redirectRoute('programmes.edition', $programme, navigate: true);
    }
}; ?>

<div>
    <x-ui.page-header
        title="Programmes"
        description="Catalogue des programmes : unités d'enseignement, matières et règles d'évaluation."
        :breadcrumbs="[['label' => 'Programmes']]"
    >
        <x-slot:actions>
            @can('create', App\Models\Programme::class)
                <flux:button variant="primary" icon="plus" wire:click="ouvrirCreation">Nouveau brouillon</flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <flux:callout class="mb-6" icon="information-circle" variant="secondary">
        <flux:callout.text>
            Les programmes importés des fiches sont au statut « brouillon » : ce ne sont pas des programmes officiels
            tant qu'ils ne sont pas validés.
        </flux:callout.text>
    </flux:callout>

    <div class="app-card">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-[1fr_9rem_11rem_11rem_auto_auto]">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher une spécialité" clearable aria-label="Rechercher un programme" />

            <flux:select wire:model.live="filtreNiveau" aria-label="Filtrer par niveau">
                <flux:select.option value="">Tous les niveaux</flux:select.option>
                @foreach (\App\Enums\Niveau::cases() as $niveau)
                    <flux:select.option :value="$niveau->value" wire:key="niv-{{ $niveau->value }}">{{ $niveau->value }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="filtreAnnee" aria-label="Filtrer par année universitaire">
                <flux:select.option value="">Toutes les années</flux:select.option>
                @foreach ($this->annees as $annee)
                    <flux:select.option :value="$annee->id" wire:key="annee-{{ $annee->id }}">{{ $annee->libelle }}</flux:select.option>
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

        <div wire:loading.class="opacity-60" wire:target="search,filtreAnnee,filtreNiveau,filtreStatut,perPage,gotoPage,nextPage,previousPage" class="transition-opacity">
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
                                        @if ($programme->statut->editableEnBrouillon())
                                            @can('modifier', $programme)
                                                <flux:button size="sm" variant="ghost" icon="pencil-square" :href="route('programmes.edition', $programme)" wire:navigate>Éditer</flux:button>
                                            @endcan
                                        @endif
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
    <flux:modal name="programme-creation" class="w-full md:w-lg">
        <form wire:submit="creer" class="space-y-6">
            <div>
                <flux:heading size="lg">Nouveau brouillon de programme</flux:heading>
                <flux:subheading>Le programme est créé au statut « brouillon ». Spécialité et année peuvent être précisées plus tard ; elles sont exigées pour l'approbation.</flux:subheading>
            </div>
            <flux:select wire:model="nouveau.niveau" label="Niveau" required>
                @foreach (Niveau::cases() as $niveau)
                    <flux:select.option :value="$niveau->value">{{ $niveau->value }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="nouveau.specialite_id" label="Spécialité">
                <flux:select.option value="">Non définie</flux:select.option>
                @foreach ($this->specialites as $specialite)
                    <flux:select.option :value="$specialite->id" wire:key="nv-spec-{{ $specialite->id }}">{{ $specialite->intitule }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="nouveau.annee_universitaire_id" label="Année universitaire">
                <flux:select.option value="">Non définie (modèle)</flux:select.option>
                @foreach ($this->annees as $annee)
                    <flux:select.option :value="$annee->id" wire:key="nv-annee-{{ $annee->id }}">{{ $annee->libelle }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="creer">Créer le brouillon</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
