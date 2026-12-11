<?php

use App\Models\AffectationEnseignant;
use App\Models\Programme;
use App\Services\AffectationEnseignantService;
use App\Services\ProgrammeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Détail du programme')] class extends Component {
    public Programme $programme;

    public function mount(Programme $programme): void
    {
        Gate::authorize('view', $programme);

        $this->programme = $programme;
    }

    /**
     * Programme avec unités, matières et règles d'évaluation (chargé par ProgrammeService).
     */
    #[Computed]
    public function structure(): Programme
    {
        return app(ProgrammeService::class)->charger($this->programme);
    }

    /**
     * Enseignant en vigueur de chaque matière du programme, en une seule requête.
     *
     * @return Collection<int, AffectationEnseignant>
     */
    #[Computed]
    public function enseignants(): Collection
    {
        $ids = $this->structure->unites->flatMap(fn ($unite) => $unite->matieres->pluck('id'))->all();

        return app(AffectationEnseignantService::class)->enVigueurPourMatieres($ids);
    }

    #[On('affectation-modifiee')]
    public function rafraichir(): void
    {
        unset($this->enseignants);
    }

    #[On('programme-modifie')]
    public function rafraichirStatut(): void
    {
        $this->programme->refresh();
        unset($this->structure);
    }
}; ?>

<div>
    @php
        $programme = $this->structure;
        $intitule = $programme->niveau->value.($programme->specialite ? ' · '.$programme->specialite->intitule : '');
        $parSemestre = $programme->unites->groupBy('semestre');
        $nombreDeMatieres = $programme->unites->sum(fn ($unite) => $unite->matieres->count());
    @endphp

    <x-ui.page-header
        :title="$intitule"
        :description="$programme->anneeUniversitaire ? 'Année universitaire '.$programme->anneeUniversitaire->libelle : 'Programme'"
        :breadcrumbs="[['label' => 'Programmes', 'href' => route('programmes.index')], ['label' => $intitule]]"
    >
        <x-slot:actions>
            <x-ui.badge-programme :statut="$programme->statut" />
            @can('viewAny', App\Models\CorrectionDonnees::class)
                <flux:button icon="clipboard-document-check" :href="route('corrections.index', ['programme' => $programme->id])" wire:navigate>Anomalies et corrections</flux:button>
            @endcan
            @can('voirProgramme', [App\Models\ResultatAcademique::class, $programme])
                <flux:button icon="calculator" :href="route('programmes.resultats', $programme)" wire:navigate>Résultats</flux:button>
            @endcan
            @can('voirProgramme', [App\Models\SessionControle::class, $programme])
                <flux:button icon="arrow-path-rounded-square" :href="route('programmes.controle', $programme)" wire:navigate>Contrôle</flux:button>
            @endcan
            @can('voirProgramme', [App\Models\ChoixOption::class, $programme])
                <flux:button icon="squares-plus" :href="route('programmes.options', $programme)" wire:navigate>Options</flux:button>
            @endcan
            @can('voirProgramme', [App\Models\DecisionProgression::class, $programme])
                <flux:button icon="forward" :href="route('programmes.progression', $programme)" wire:navigate>Progression</flux:button>
            @endcan
            @if ($programme->statut->editableEnBrouillon())
                @can('modifier', $programme)
                    <flux:button variant="primary" icon="pencil-square" :href="route('programmes.edition', $programme)" wire:navigate>Éditer le brouillon</flux:button>
                @endcan
            @endif
            <flux:button icon="arrow-left" :href="route('programmes.index')" wire:navigate>Retour</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($programme->statut->value === 'brouillon')
        <flux:callout class="mb-6" icon="exclamation-triangle" variant="warning">
            <flux:callout.heading>Programme en brouillon</flux:callout.heading>
            <flux:callout.text>
                Ces données sont importées des fiches{{ $programme->source_document ? ' ('.$programme->source_document.')' : '' }} et ne sont pas officielles.
                Les valeurs « à confirmer » et les anomalies signalées doivent être vérifiées avant validation.
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-3">
        <x-ui.stat-card label="Unités d'enseignement" :value="$programme->unites->count()" icon="academic-cap" />
        <x-ui.stat-card label="Matières (ECUE)" :value="$nombreDeMatieres" icon="book-open" />
        <x-ui.stat-card label="Semestres" :value="$parSemestre->count()" icon="calendar-days" />
    </div>

    @forelse ($parSemestre as $semestre => $unites)
        <section class="mt-8" wire:key="semestre-{{ $semestre }}">
            <flux:heading size="lg" level="2">Semestre {{ $semestre }}</flux:heading>

            <div class="mt-3 space-y-4">
                @foreach ($unites as $unite)
                    <article class="app-card" wire:key="unite-{{ $unite->id }}">
                        <header class="flex flex-wrap items-start justify-between gap-3 app-toolbar">
                            <div class="min-w-0">
                                <flux:heading>{{ $unite->code }} · {{ $unite->intitule }}</flux:heading>
                                <div class="mt-2 flex flex-wrap gap-2 text-sm">
                                    <flux:badge size="sm" color="zinc">Crédits : {{ $unite->credits ?? '—' }}</flux:badge>
                                    <flux:badge size="sm" color="zinc">Coefficient : {{ $unite->coefficient === null ? '—' : number_format((float) $unite->coefficient, 2, ',', ' ') }}</flux:badge>
                                    @if ($unite->regime)
                                        <flux:badge size="sm" color="zinc">{{ $unite->regime->value === 'mixte' ? 'Régime mixte' : 'Contrôle continu' }}</flux:badge>
                                    @endif
                                    @if ($unite->optionnelle)
                                        <flux:badge size="sm" color="indigo">Optionnelle</flux:badge>
                                    @endif
                                    @if ($unite->statut_donnees->value === 'a_confirmer')
                                        <flux:badge size="sm" color="amber">À confirmer</flux:badge>
                                    @endif
                                </div>
                            </div>
                        </header>

                        @if (! empty($unite->anomalies))
                            <div class="border-b border-line bg-warning-soft px-4 py-2 text-sm text-warning">
                                <strong>Anomalies signalées :</strong> {{ implode(' ; ', $unite->anomalies) }}
                            </div>
                        @endif

                        @if ($unite->matieres->isEmpty())
                            <x-ui.empty-state icon="book-open" title="Aucune matière" description="Cette unité ne contient aucune matière." />
                        @else
                            <div class="overflow-x-auto">
                                <flux:table>
                                    <flux:table.columns>
                                        <flux:table.column>Matière</flux:table.column>
                                        <flux:table.column class="hidden lg:table-cell">Code</flux:table.column>
                                        <flux:table.column class="hidden md:table-cell" align="end">C / TD / TP (h)</flux:table.column>
                                        <flux:table.column align="end">Cr.</flux:table.column>
                                        <flux:table.column align="end">Coef.</flux:table.column>
                                        <flux:table.column class="hidden lg:table-cell">Évaluation</flux:table.column>
                                        <flux:table.column>Enseignant</flux:table.column>
                                        <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                                    </flux:table.columns>
                                    <flux:table.rows>
                                        @foreach ($unite->matieres as $ecue)
                                            @php
                                                $affectation = $this->enseignants->get($ecue->id);
                                            @endphp
                                            <flux:table.row :key="$ecue->id">
                                                <flux:table.cell variant="strong">
                                                    <flux:link :href="route('matieres.show', $ecue->matiere_id)" wire:navigate>{{ $ecue->matiere->intitule }}</flux:link>
                                                    @if (! empty($ecue->anomalies))
                                                        <flux:badge class="ms-1" size="sm" color="amber" icon="exclamation-triangle" title="{{ implode(' ; ', $ecue->anomalies) }}">Anomalie</flux:badge>
                                                    @endif
                                                </flux:table.cell>
                                                <flux:table.cell class="hidden lg:table-cell">{{ $ecue->code_ecue ?? '—' }}</flux:table.cell>
                                                <flux:table.cell class="hidden tabular md:table-cell" align="end">
                                                    {{ (float) ($ecue->heures_cours ?? 0) }} / {{ (float) ($ecue->heures_td ?? 0) }} / {{ (float) ($ecue->heures_tp ?? 0) }}
                                                </flux:table.cell>
                                                <flux:table.cell align="end" class="tabular">{{ $ecue->credits ?? '—' }}</flux:table.cell>
                                                <flux:table.cell align="end" class="tabular">{{ $ecue->coefficient === null ? '—' : number_format((float) $ecue->coefficient, 2, ',', ' ') }}</flux:table.cell>
                                                <flux:table.cell class="hidden lg:table-cell">
                                                    @if ($ecue->regles->isNotEmpty())
                                                        <div class="flex flex-wrap gap-1">
                                                            @foreach ($ecue->regles as $regle)
                                                                <flux:badge size="sm" color="zinc">{{ $regle->composante->code }} {{ rtrim(rtrim((string) $regle->poids, '0'), '.') }} %</flux:badge>
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        <flux:badge size="sm" color="zinc">{{ match ($ecue->evaluation_statut->value) {
                                                            'verifie' => 'Vérifiée',
                                                            'incomplet' => 'Incomplète',
                                                            'non_confirme' => 'Non confirmée',
                                                            default => 'Absente',
                                                        } }}</flux:badge>
                                                    @endif
                                                </flux:table.cell>
                                                <flux:table.cell>
                                                    @if ($affectation)
                                                        {{ $affectation->enseignant->nom }} {{ $affectation->enseignant->prenom }}
                                                    @else
                                                        <span class="text-zinc-400">Non affecté</span>
                                                    @endif
                                                </flux:table.cell>
                                                <flux:table.cell align="end">
                                                    @if ($programme->statut->structureModifiable())
                                                        @can('modifier', $programme)
                                                            <flux:button size="sm" variant="ghost" icon="scale" wire:click="$dispatch('ponderations-ouvrir', { programmeMatiereId: {{ $ecue->id }} })">Pondérations</flux:button>
                                                        @endcan
                                                    @endif
                                                    @can('viewAny', App\Models\AffectationEnseignant::class)
                                                        <flux:button size="sm" variant="ghost" icon="arrows-right-left" wire:click="$dispatch('affectations-ouvrir', { programmeMatiereId: {{ $ecue->id }} })">Enseignants</flux:button>
                                                    @endcan
                                                </flux:table.cell>
                                            </flux:table.row>
                                        @endforeach
                                    </flux:table.rows>
                                </flux:table>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <div class="app-card mt-6">
            <x-ui.empty-state icon="academic-cap" title="Programme vide" description="Ce programme ne contient encore aucune unité d'enseignement." />
        </div>
    @endforelse

    <livewire:pages::programmes.cycle-vie :programme="$programme" />

    @can('viewAny', App\Models\AffectationEnseignant::class)
        <livewire:pages::programmes.affectations />
    @endcan

    @can('modifier', $programme)
        <livewire:pages::programmes.ponderations />
    @endcan
</div>
