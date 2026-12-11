<?php

use App\Http\Requests\IndexNoteRequest;
use App\Models\Etudiant;
use App\Models\Matiere;
use App\Models\Note;
use App\Services\NoteService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Notes')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'etudiant')]
    public string $filtreEtudiant = '';

    #[Url(as: 'matiere')]
    public string $filtreMatiere = '';

    #[Url(as: 'type')]
    public string $filtreType = '';

    #[Url]
    public string $sortBy = 'created_at';

    #[Url]
    public string $sortDir = 'desc';

    public int $perPage = 15;

    /** Autorisation au montage du composant : la page n'est jamais rendue sans le droit « viewAny ». */
    public function mount(): void
    {
        Gate::authorize('viewAny', Note::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreEtudiant(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreMatiere(): void
    {
        $this->resetPage();
    }

    public function updatedFiltreType(): void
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
        if (! in_array($champ, IndexNoteRequest::TRIS_AUTORISES, true)) {
            return;
        }

        $this->sortDir = $this->sortBy === $champ && $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $champ;
        $this->resetPage();
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset('search', 'filtreEtudiant', 'filtreMatiere', 'filtreType');
        $this->resetPage();
    }

    #[Computed]
    public function notes(): LengthAwarePaginator
    {
        Gate::authorize('viewAny', Note::class);

        return app(NoteService::class)->paginer([
            'search' => $this->search,
            'etudiant_id' => $this->filtreEtudiant,
            'matiere_id' => $this->filtreMatiere,
            'type' => $this->filtreType,
            'sort_by' => $this->sortBy,
            'sort_dir' => $this->sortDir,
            'per_page' => $this->perPage,
        ]);
    }

    /** Étudiant ciblé par le filtre d'URL « ?etudiant= » (lien depuis un profil), affiché en puce. */
    #[Computed]
    public function etudiantFiltre(): ?Etudiant
    {
        return $this->filtreEtudiant === '' ? null : Etudiant::query()->find((int) $this->filtreEtudiant, ['id', 'nom', 'prenom']);
    }

    #[Computed]
    public function matieres(): Collection
    {
        return Matiere::query()->orderBy('intitule')->get(['id', 'intitule']);
    }

    #[Computed]
    public function aDesFiltres(): bool
    {
        return $this->search !== '' || $this->filtreEtudiant !== '' || $this->filtreMatiere !== '' || $this->filtreType !== '';
    }

    /** Rafraîchit la liste après saisie, modification ou suppression (événement du formulaire). */
    #[On('note-enregistree')]
    public function rafraichir(): void
    {
        unset($this->notes);
    }
}; ?>

<div>
    <x-ui.page-header
        title="Notes"
        description="Saisie et suivi des notes de DS, d'examen et de TP."
        :breadcrumbs="[['label' => 'Notes']]"
    >
        <x-slot:actions>
            @can('create', App\Models\Note::class)
                <flux:button variant="primary" icon="plus" wire:click="$dispatch('note-formulaire')">Saisir une note</flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="app-card">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-4">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher un étudiant (nom, e-mail, classe)" clearable aria-label="Rechercher un étudiant" />

            <flux:select wire:model.live="filtreMatiere" aria-label="Filtrer par matière">
                <flux:select.option value="">Toutes les matières</flux:select.option>
                @foreach ($this->matieres as $matiere)
                    <flux:select.option :value="$matiere->id" wire:key="f-mat-{{ $matiere->id }}">{{ $matiere->intitule }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="filtreType" aria-label="Filtrer par type de note">
                <flux:select.option value="">Tous les types</flux:select.option>
                @foreach (\App\Enums\TypeNote::cases() as $cas)
                    <flux:select.option :value="$cas->value" wire:key="f-type-{{ $cas->value }}">{{ $cas->value === 'EXAMEN' ? 'Examen' : $cas->value }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex gap-2">
                <flux:select wire:model.live="perPage" aria-label="Lignes par page">
                    @foreach ([10, 15, 25, 50] as $taille)
                        <flux:select.option :value="$taille">{{ $taille }} / page</flux:select.option>
                    @endforeach
                </flux:select>
                @if ($this->aDesFiltres)
                    <flux:button variant="ghost" icon="x-mark" wire:click="reinitialiserFiltres" aria-label="Réinitialiser les filtres" />
                @endif
            </div>

            @if ($this->etudiantFiltre)
                <div class="sm:col-span-2 lg:col-span-4">
                    <flux:badge color="zinc">
                        Étudiant : {{ $this->etudiantFiltre->nom }} {{ $this->etudiantFiltre->prenom }}
                        <flux:badge.close wire:click="$set('filtreEtudiant', '')" aria-label="Retirer le filtre étudiant" />
                    </flux:badge>
                </div>
            @endif
        </div>

        <div wire:loading.class="opacity-60" wire:target="search,filtreEtudiant,filtreMatiere,filtreType,perPage,trier,gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->notes->isEmpty())
                @if ($this->aDesFiltres)
                    <x-ui.empty-state icon="magnifying-glass" title="Aucun résultat" description="Aucune note ne correspond à ces filtres.">
                        <flux:button size="sm" wire:click="reinitialiserFiltres">Réinitialiser les filtres</flux:button>
                    </x-ui.empty-state>
                @else
                    <x-ui.empty-state icon="clipboard-document-list" title="Aucune note" description="Aucune note n'est encore enregistrée.">
                        @can('create', App\Models\Note::class)
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="$dispatch('note-formulaire')">Saisir la première note</flux:button>
                        @endcan
                    </x-ui.empty-state>
                @endif
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Étudiant</flux:table.column>
                            <flux:table.column>Matière</flux:table.column>
                            <flux:table.column sortable :sorted="$sortBy === 'type'" :direction="$sortDir" wire:click="trier('type')">Type</flux:table.column>
                            <flux:table.column align="end" sortable :sorted="$sortBy === 'valeur'" :direction="$sortDir" wire:click="trier('valeur')">Note</flux:table.column>
                            <flux:table.column class="hidden md:table-cell" sortable :sorted="$sortBy === 'created_at'" :direction="$sortDir" wire:click="trier('created_at')">Saisie le</flux:table.column>
                            <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->notes as $note)
                                <flux:table.row :key="$note->id">
                                    <flux:table.cell variant="strong">
                                        <flux:link :href="route('etudiants.show', $note->etudiant_id)" wire:navigate>{{ $note->etudiant->nom }} {{ $note->etudiant->prenom }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $note->matiere->intitule }}</flux:table.cell>
                                    <flux:table.cell><x-ui.badge-type-note :type="$note->type" /></flux:table.cell>
                                    <flux:table.cell align="end"><x-ui.note-valeur :valeur="$note->valeur" /> <span class="text-zinc-400">/ 20</span></flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">{{ $note->created_at?->format('d/m/Y H:i') }}</flux:table.cell>
                                    <flux:table.cell align="end">
                                        <div class="flex justify-end gap-1">
                                            @can('update', $note)
                                                <flux:button size="sm" variant="ghost" icon="pencil-square" aria-label="Modifier la note" wire:click="$dispatch('note-formulaire', { noteId: {{ $note->id }} })" />
                                            @endcan
                                            @can('delete', $note)
                                                <flux:button size="sm" variant="ghost" icon="trash" aria-label="Supprimer la note" wire:click="$dispatch('note-suppression', { noteId: {{ $note->id }} })" />
                                            @endcan
                                            @if ($note->programme_matiere_id !== null)
                                                <flux:badge size="sm" color="zinc">{{ $note->feuille_notes_id !== null ? 'Publiée' : 'Programme' }}</flux:badge>
                                            @endif
                                        </div>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->notes" class="app-card-footer" />
            @endif
        </div>
    </div>

    <livewire:pages::notes.form />
</div>
