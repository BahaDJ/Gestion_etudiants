<?php

use App\Models\Matiere;
use App\Models\ProgrammeMatiere;
use App\Services\MatiereService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Détail de la matière')] class extends Component {
    public Matiere $matiere;

    public function mount(Matiere $matiere): void
    {
        Gate::authorize('view', $matiere);

        $this->matiere = app(MatiereService::class)->charger($matiere);
    }

    /**
     * Programmes dans lesquels la matière est enseignée (configuration de la matière par programme).
     *
     * @return Collection<int, ProgrammeMatiere>
     */
    #[Computed]
    public function configurations(): Collection
    {
        return ProgrammeMatiere::query()
            ->where('matiere_id', $this->matiere->id)
            ->with(['unite.programme.specialite'])
            ->orderBy('unite_enseignement_id')
            ->get();
    }
}; ?>

<div>
    <x-ui.page-header
        :title="$matiere->intitule"
        description="Détail de la matière et programmes dans lesquels elle est enseignée."
        :breadcrumbs="[['label' => 'Matières', 'href' => route('matieres.index')], ['label' => $matiere->intitule]]"
    >
        <x-slot:actions>
            <flux:button icon="arrow-left" :href="route('matieres.index')" wire:navigate>Retour</flux:button>
            <flux:button icon="clipboard-document-list" :href="route('notes.index', ['matiere' => $matiere->id])" wire:navigate>Voir les notes</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card label="Coefficient" :value="$matiere->coefficient === null ? '—' : number_format((float) $matiere->coefficient, 2, ',', ' ')" :hint="$matiere->coefficient === null ? 'Non défini : non comptée dans les moyennes' : null" icon="academic-cap" />
        <x-ui.stat-card label="Enseignant responsable" :value="$matiere->enseignant ? $matiere->enseignant->nom : '—'" :hint="$matiere->enseignant?->prenom" icon="users" />
        <x-ui.stat-card label="Notes enregistrées" :value="$matiere->notes_count" icon="clipboard-document-list" />
        <x-ui.stat-card label="État" :value="$matiere->actif ? 'Active' : 'Inactive'" :hint="$matiere->code" icon="check-circle" />
    </div>

    @if ($matiere->description)
        <section class="app-card mt-6 p-5">
            <flux:heading>Description</flux:heading>
            <flux:text class="mt-2">{{ $matiere->description }}</flux:text>
        </section>
    @endif

    <section class="app-card mt-6">
        <div class="p-5 pb-3">
            <flux:heading>Programmes</flux:heading>
            <flux:text class="text-sm">Unités d'enseignement qui comprennent cette matière.</flux:text>
        </div>

        @if ($this->configurations->isEmpty())
            <x-ui.empty-state icon="academic-cap" title="Aucun programme" description="Cette matière n'est rattachée à aucun programme." />
        @else
            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Programme</flux:table.column>
                        <flux:table.column>Unité d'enseignement</flux:table.column>
                        <flux:table.column>Code ECUE</flux:table.column>
                        <flux:table.column align="end">Crédits</flux:table.column>
                        <flux:table.column align="end">Coef.</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->configurations as $configuration)
                            <flux:table.row :key="$configuration->id">
                                <flux:table.cell>
                                    <flux:link :href="route('programmes.show', $configuration->unite->programme)" wire:navigate>
                                        {{ $configuration->unite->programme->niveau->value }}@if ($configuration->unite->programme->specialite) · {{ $configuration->unite->programme->specialite->intitule }}@endif
                                    </flux:link>
                                </flux:table.cell>
                                <flux:table.cell>S{{ $configuration->unite->semestre }} · {{ $configuration->unite->code }}</flux:table.cell>
                                <flux:table.cell>{{ $configuration->code_ecue ?? '—' }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular">{{ $configuration->credits ?? '—' }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular">{{ $configuration->coefficient === null ? '—' : number_format((float) $configuration->coefficient, 2, ',', ' ') }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
        @endif
    </section>
</div>
