<?php

use App\Http\Requests\StoreClasseRequest;
use App\Models\Classe;
use App\Models\Programme;
use App\Services\ClasseService;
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

new #[Title('Classes')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'statut')]
    public string $filtreStatut = 'actives';

    #[Url(as: 'programme')]
    public string $filtreProgramme = '';

    public int $perPage = 15;

    public string $code = '';
    public string $nom = '';
    public string $programme_id = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Classe::class);
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['search', 'filtreStatut', 'filtreProgramme', 'perPage'], true)) {
            $this->perPage = in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
            $this->resetPage();
        }
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset('search', 'filtreStatut', 'filtreProgramme');
        $this->resetPage();
    }

    #[Computed]
    public function classes(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', Classe::class);

        return app(ClasseService::class)->paginer([
            'search' => $this->search,
            'statut' => in_array($this->filtreStatut, ['actives', 'archivees'], true) ? $this->filtreStatut : null,
            'programme_id' => ctype_digit($this->filtreProgramme) ? $this->filtreProgramme : null,
            'per_page' => $this->perPage,
        ]);
    }

    /**
     * Programmes proposés : filtres (ceux qui ont des classes) et création (validés uniquement).
     *
     * @return Collection<int, Programme>
     */
    #[Computed]
    public function programmes(): Collection
    {
        return Programme::query()->with('specialite', 'anneeUniversitaire')
            ->where(fn ($q) => $q->has('classes')->orWhere('statut', 'valide'))
            ->orderBy('niveau')->get();
    }

    #[Computed]
    public function aDesFiltres(): bool
    {
        return $this->search !== '' || $this->filtreStatut !== 'actives' || $this->filtreProgramme !== '';
    }

    public function ouvrirCreation(): void
    {
        Gate::authorize('create', Classe::class);

        $this->reset('code', 'nom', 'programme_id');
        $this->resetValidation();
        Flux::modal('classe-form')->show();
    }

    public function creer(): void
    {
        Gate::authorize('create', Classe::class);

        $this->code = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->code) ?? '');
        $this->nom = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->nom) ?? '');
        $requete = ReglesFormulaire::pour(StoreClasseRequest::class);
        /** @var array{code: string, nom: string, programme_id?: string|null} $donnees */
        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, ['code', 'nom', 'programme_id']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        $classe = app(ClasseService::class)->creer($donnees);

        Flux::modal('classe-form')->close();
        Flux::toast(variant: 'success', text: "Classe {$classe->code} créée.");
        $this->redirectRoute('classes.show', $classe, navigate: true);
    }
}; ?>

<div>
    <x-ui.page-header
        title="Classes"
        description="Groupes d'étudiants, programme suivi et effectifs."
        :breadcrumbs="[['label' => 'Classes']]"
    >
        <x-slot:actions>
            @can('create', App\Models\Classe::class)
                <flux:button variant="primary" icon="plus" wire:click="ouvrirCreation">Nouvelle classe</flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="app-card">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-[1fr_12rem_16rem_auto_auto]">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher par code ou nom" clearable aria-label="Rechercher une classe" />

            <flux:select wire:model.live="filtreStatut" aria-label="Filtrer par statut">
                <flux:select.option value="actives">Actives</flux:select.option>
                <flux:select.option value="archivees">Archivées</flux:select.option>
                <flux:select.option value="toutes">Toutes</flux:select.option>
            </flux:select>

            <flux:select wire:model.live="filtreProgramme" aria-label="Filtrer par programme">
                <flux:select.option value="">Tous les programmes</flux:select.option>
                @foreach ($this->programmes as $programme)
                    <flux:select.option :value="$programme->id" wire:key="filtre-prog-{{ $programme->id }}">{{ $programme->libelleCourt() }}</flux:select.option>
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

        <div wire:loading.class="opacity-60" wire:target="search,filtreStatut,filtreProgramme,perPage,gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->classes->isEmpty())
                @if ($this->aDesFiltres)
                    <x-ui.empty-state icon="magnifying-glass" title="Aucun résultat" description="Aucune classe ne correspond à ces critères.">
                        <flux:button size="sm" wire:click="reinitialiserFiltres">Réinitialiser les filtres</flux:button>
                    </x-ui.empty-state>
                @else
                    <x-ui.empty-state icon="rectangle-group" title="Aucune classe" description="Aucune classe active n'est enregistrée.">
                        @can('create', App\Models\Classe::class)
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="ouvrirCreation">Créer la première classe</flux:button>
                        @endcan
                    </x-ui.empty-state>
                @endif
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Code</flux:table.column>
                            <flux:table.column class="hidden sm:table-cell">Nom</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">Programme</flux:table.column>
                            <flux:table.column align="end">Étudiants</flux:table.column>
                            <flux:table.column class="hidden lg:table-cell" align="end">Inscriptions actives</flux:table.column>
                            <flux:table.column>Statut</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->classes as $classe)
                                <flux:table.row :key="$classe->id">
                                    <flux:table.cell variant="strong">
                                        <flux:link :href="route('classes.show', $classe)" wire:navigate>{{ $classe->code }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden sm:table-cell">{{ $classe->nom }}</flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">
                                        @if ($classe->programme)
                                            {{ $classe->programme->libelleCourt() }}
                                        @else
                                            <flux:badge size="sm" color="zinc">Non rattachée</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell align="end" class="tabular">{{ $classe->etudiants_count }}</flux:table.cell>
                                    <flux:table.cell class="hidden tabular lg:table-cell" align="end">{{ $classe->inscriptions_actives_count }}</flux:table.cell>
                                    <flux:table.cell>
                                        @if ($classe->actif)
                                            <flux:badge size="sm" color="green">Active</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="zinc">Archivée</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->classes" class="app-card-footer" />
            @endif
        </div>
    </div>

    <flux:modal name="classe-form" class="w-full md:w-lg">
        <form wire:submit="creer" class="space-y-6">
            <div>
                <flux:heading size="lg">Nouvelle classe</flux:heading>
                <flux:subheading>Le code est unique (sans tenir compte des majuscules).</flux:subheading>
            </div>

            <flux:input wire:model="code" label="Code" required maxlength="30" autocomplete="off" />
            <flux:input wire:model="nom" label="Nom" required maxlength="100" autocomplete="off" />

            <flux:select wire:model="programme_id" label="Programme" description="Facultatif. Seuls les programmes validés sont proposés.">
                <flux:select.option value="">Aucun pour l'instant</flux:select.option>
                @foreach ($this->programmes->filter(fn ($p) => $p->estValide()) as $programme)
                    <flux:select.option :value="$programme->id" wire:key="form-prog-{{ $programme->id }}">{{ $programme->libelleCourt() }}</flux:select.option>
                @endforeach
            </flux:select>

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
