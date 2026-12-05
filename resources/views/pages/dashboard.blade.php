<?php

use App\Services\StatistiquesService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tableau de bord')] class extends Component {
    #[Computed]
    public function estAdmin(): bool
    {
        return Gate::allows('voir-statistiques');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function stats(): array
    {
        return app(StatistiquesService::class)->tableauDeBord();
    }

    #[Computed]
    public function notesRecentes(): Collection
    {
        return app(StatistiquesService::class)->notesRecentes(6);
    }
}; ?>

<div>
    <x-ui.page-header
        title="Tableau de bord"
        description="Vue d'ensemble de la scolarité : effectifs, programmes et notes saisies."
    />

    @if (! $this->estAdmin)
        <flux:callout icon="information-circle" variant="secondary">
            <flux:callout.heading>Accès restreint</flux:callout.heading>
            <flux:callout.text>
                La gestion des étudiants, des matières, des notes et des programmes est réservée aux administrateurs.
                Contactez un administrateur si vous avez besoin d'un accès.
            </flux:callout.text>
        </flux:callout>
    @else
        @php
            $stats = $this->stats;
            $maxType = max(1, ...array_values($stats['notes']['par_type']));
            $maxEffectif = max(1, ...array_merge([1], array_column($stats['effectif_par_classe'], 'effectif')));
        @endphp

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <x-ui.stat-card label="Étudiants" :value="$stats['etudiants']" icon="users" :href="route('etudiants.index')" />
            <x-ui.stat-card label="Matières" :value="$stats['matieres']" icon="book-open" :href="route('matieres.index')" />
            <x-ui.stat-card label="Classes" :value="$stats['classes']['total']" :hint="$stats['classes']['actives'].' active(s)'" icon="building-library" />
            <x-ui.stat-card label="Programmes" :value="$stats['programmes']['total']" :hint="$stats['programmes']['valides'].' validé(s)'" icon="academic-cap" :href="route('programmes.index')" />
            <x-ui.stat-card label="Notes saisies" :value="$stats['notes']['total']" icon="clipboard-document-list" :href="route('notes.index')" />
        </div>

        @php
            // Tri décroissant sur le coefficient : PostgreSQL place les valeurs nulles en premier.
            $aTraiter = [
                ['valeur' => $stats['a_traiter']['matieres_sans_coefficient'], 'libelle' => 'Matières sans coefficient', 'aide' => 'Exclues des moyennes générales.', 'icone' => 'book-open', 'href' => route('matieres.index', ['sortBy' => 'coefficient', 'sortDir' => 'desc'])],
                ['valeur' => $stats['a_traiter']['etudiants_sans_note'], 'libelle' => 'Étudiants sans aucune note', 'aide' => 'Aucune moyenne calculable.', 'icone' => 'users', 'href' => route('etudiants.index', ['sans-note' => 1])],
                ['valeur' => $stats['a_traiter']['programmes_brouillon'], 'libelle' => 'Programmes en brouillon', 'aide' => 'Saisie de notes impossible tant qu\'ils ne sont pas validés.', 'icone' => 'academic-cap', 'href' => route('programmes.index', ['statut' => 'brouillon'])],
            ];
        @endphp

        <section class="app-card mt-6" aria-labelledby="a-traiter">
            <div class="px-5 pt-4">
                <flux:heading id="a-traiter">À traiter</flux:heading>
            </div>
            <ul class="grid divide-y divide-line sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                @foreach ($aTraiter as $point)
                    <li class="flex items-start gap-3 p-5">
                        <div @class(['rounded-lg p-2', 'bg-warning-soft text-warning' => $point['valeur'] > 0, 'bg-zinc-100 text-success dark:bg-white/5' => $point['valeur'] === 0])>
                            <flux:icon :name="$point['valeur'] > 0 ? $point['icone'] : 'check-circle'" class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="tabular text-2xl font-semibold text-zinc-900 dark:text-white">{{ $point['valeur'] }}</div>
                            @if ($point['href'] && $point['valeur'] > 0)
                                <flux:link :href="$point['href']" wire:navigate class="text-sm">{{ $point['libelle'] }}</flux:link>
                            @else
                                <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200">{{ $point['libelle'] }}</div>
                            @endif
                            <flux:text class="mt-0.5 text-xs">{{ $point['valeur'] > 0 ? $point['aide'] : 'Rien à signaler.' }}</flux:text>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="app-card p-5">
                <flux:heading>Notes par type</flux:heading>
                <flux:text class="text-sm">Nombre de notes enregistrées pour chaque type d'évaluation.</flux:text>

                @if ($stats['notes']['total'] === 0)
                    <x-ui.empty-state icon="clipboard-document-list" title="Aucune note" description="Les notes saisies apparaîtront ici.">
                        <flux:button size="sm" variant="primary" :href="route('notes.index')" wire:navigate>Saisir une note</flux:button>
                    </x-ui.empty-state>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($stats['notes']['par_type'] as $type => $total)
                            <li>
                                <div class="mb-1 flex items-center justify-between text-sm">
                                    <x-ui.badge-type-note :type="$type" />
                                    <span class="tabular font-medium">{{ $total }}</span>
                                </div>
                                <div class="h-2 rounded-full bg-zinc-100 dark:bg-zinc-800" role="img" aria-label="{{ $total }} notes de type {{ $type }}">
                                    <div class="h-2 rounded-full bg-brand-600" style="width: {{ round($total / $maxType * 100) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="app-card p-5">
                <flux:heading>Effectif par classe</flux:heading>
                <flux:text class="text-sm">Les classes comptant le plus d'étudiants.</flux:text>

                @if (count($stats['effectif_par_classe']) === 0)
                    <x-ui.empty-state icon="building-library" title="Aucune classe" description="Aucune classe n'est enregistrée." />
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($stats['effectif_par_classe'] as $classe)
                            <li wire:key="classe-{{ $classe['classe_id'] }}">
                                <div class="mb-1 flex items-center justify-between gap-2 text-sm">
                                    <span class="truncate">{{ $classe['code'] }} <span class="text-zinc-500 dark:text-zinc-400">· {{ $classe['nom'] }}</span></span>
                                    <span class="tabular font-medium">{{ $classe['effectif'] }}</span>
                                </div>
                                <div class="h-2 rounded-full bg-zinc-100 dark:bg-zinc-800" role="img" aria-label="{{ $classe['effectif'] }} étudiants en {{ $classe['code'] }}">
                                    <div class="h-2 rounded-full bg-secondary-500" style="width: {{ round($classe['effectif'] / $maxEffectif * 100) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <section class="app-card mt-6">
            <div class="flex items-center justify-between gap-3 p-5 pb-3">
                <div>
                    <flux:heading>Dernières notes saisies</flux:heading>
                    <flux:text class="text-sm">Les six enregistrements les plus récents.</flux:text>
                </div>
                <flux:button size="sm" :href="route('notes.index')" wire:navigate icon-trailing="arrow-right">Toutes les notes</flux:button>
            </div>

            @if ($this->notesRecentes->isEmpty())
                <x-ui.empty-state icon="clipboard-document-list" title="Aucune note récente" />
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Étudiant</flux:table.column>
                            <flux:table.column>Matière</flux:table.column>
                            <flux:table.column>Type</flux:table.column>
                            <flux:table.column align="end">Note</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->notesRecentes as $note)
                                <flux:table.row :key="$note->id">
                                    <flux:table.cell>
                                        <flux:link :href="route('etudiants.show', $note->etudiant_id)" wire:navigate>{{ $note->etudiant->prenom }} {{ $note->etudiant->nom }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $note->matiere->intitule }}</flux:table.cell>
                                    <flux:table.cell><x-ui.badge-type-note :type="$note->type" /></flux:table.cell>
                                    <flux:table.cell align="end"><x-ui.note-valeur :valeur="$note->valeur" /> <span class="text-zinc-400">/ 20</span></flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            @endif
        </section>

        <flux:callout class="mt-6" icon="information-circle" variant="secondary">
            <flux:callout.heading>Indicateurs volontairement absents</flux:callout.heading>
            <flux:callout.text>
                Les moyennes de classe, classements et exports de résultats ne sont pas proposés : ils dépendent de règles
                académiques non encore confirmées (moyennes d'UE, de semestre et d'année, validation, mentions officielles).
            </flux:callout.text>
        </flux:callout>
    @endif
</div>
