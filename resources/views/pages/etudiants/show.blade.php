<?php

use App\Models\Etudiant;
use App\Services\ResultatEtudiantService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profil étudiant')] class extends Component {
    public Etudiant $etudiant;

    public function mount(Etudiant $etudiant): void
    {
        Gate::authorize('view', $etudiant);

        $this->etudiant = $etudiant->load('classe.programme.specialite');
    }

    /**
     * Résultats calculés exclusivement par ResultatEtudiantService (aucun calcul dans l'interface).
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function resultat(): array
    {
        return app(ResultatEtudiantService::class)->pour($this->etudiant);
    }

    /**
     * @return Collection<int, \App\Models\Note>
     */
    #[Computed]
    public function notes(): Collection
    {
        return $this->etudiant->notes()->with('matiere:id,intitule')->orderBy('matiere_id')->orderBy('type')->orderBy('id')->get();
    }

    /** Rafraîchit le profil après une saisie, modification ou suppression de note. */
    #[On('note-enregistree')]
    public function rafraichir(): void
    {
        unset($this->resultat, $this->notes);
    }

    /** Une inscription peut changer la classe courante (et donc le programme affiché). */
    #[On('inscription-modifiee')]
    public function rafraichirClasse(): void
    {
        $this->etudiant = $this->etudiant->refresh()->load('classe.programme.specialite');
    }
}; ?>

<div>
    @php
        $resultat = $this->resultat;
        $etudiant = $this->etudiant;
        $moyenne = $resultat['moyenne_generale'];
    @endphp

    <x-ui.page-header
        :title="$etudiant->prenom.' '.$etudiant->nom"
        description="Profil académique : inscriptions, notes, moyennes pondérées, mention et statut."
        :breadcrumbs="[['label' => 'Étudiants', 'href' => route('etudiants.index')], ['label' => $etudiant->prenom.' '.$etudiant->nom]]"
    >
        <x-slot:actions>
            <flux:button icon="arrow-left" :href="route('etudiants.index')" wire:navigate>Retour</flux:button>
            @can('create', App\Models\Note::class)
                <flux:button variant="primary" icon="plus" wire:click="$dispatch('note-formulaire', { etudiantId: {{ $etudiant->id }} })">Saisir une note</flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="app-card p-5">
            <flux:heading>Informations</flux:heading>
            <dl class="mt-4 space-y-3 text-sm">
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Nom complet</dt>
                    <dd class="font-medium">{{ $etudiant->prenom }} {{ $etudiant->nom }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">E-mail</dt>
                    <dd class="break-all font-medium">{{ $etudiant->email }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Classe</dt>
                    <dd class="font-medium">{{ $etudiant->classe->code }} · {{ $etudiant->classe->nom }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">Programme</dt>
                    <dd class="font-medium">
                        @if ($etudiant->classe->programme)
                            <flux:link :href="route('programmes.show', $etudiant->classe->programme)" wire:navigate>
                                {{ $etudiant->classe->programme->niveau->value }}@if ($etudiant->classe->programme->specialite) · {{ $etudiant->classe->programme->specialite->intitule }}@endif
                            </flux:link>
                        @else
                            <span class="text-zinc-500 dark:text-zinc-400">Aucun programme rattaché</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        <section class="app-card p-5 lg:col-span-2">
            <flux:heading>Résultat général</flux:heading>

            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div>
                    <flux:text class="text-sm">Moyenne générale pondérée</flux:text>
                    <div class="tabular mt-1 text-3xl font-semibold">
                        @if ($moyenne === null)
                            <span class="text-zinc-400">—</span>
                        @else
                            {{ number_format($moyenne, 2, ',', ' ') }}<span class="text-base font-normal text-zinc-500"> / 20</span>
                        @endif
                    </div>
                </div>
                <div>
                    <flux:text class="text-sm">Mention <span class="text-zinc-400">(indicative)</span></flux:text>
                    <div class="mt-2"><x-ui.badge-mention :mention="$resultat['mention']" /></div>
                </div>
                <div>
                    <flux:text class="text-sm">Statut</flux:text>
                    <div class="mt-2"><x-ui.badge-statut :statut="$resultat['statut']" /></div>
                </div>
            </div>

            @foreach ($resultat['avertissements'] as $avertissement)
                <flux:callout class="mt-4" icon="exclamation-triangle" variant="warning">
                    <flux:callout.text>{{ $avertissement }}</flux:callout.text>
                </flux:callout>
            @endforeach

            <flux:text class="mt-4 text-xs">
                Moyenne d'une matière : moyenne arithmétique de ses notes (DS, examen, TP). Moyenne générale : moyenne des matières
                pondérée par leur coefficient. Les mentions appliquent les seuils du cahier des charges et ne sont pas encore confirmées
                comme officielles ; aucune moyenne d'UE, de semestre ou d'année n'est calculée.
            </flux:text>
        </section>
    </div>

    <livewire:pages::etudiants.inscriptions :etudiant="$etudiant" />

    <livewire:pages::etudiants.compte :etudiant="$etudiant" />

    <section class="app-card mt-6">
        <div class="p-5 pb-3">
            <flux:heading>Moyennes par matière</flux:heading>
            <flux:text class="text-sm">Les matières sans coefficient ne sont pas comptées dans la moyenne générale.</flux:text>
        </div>

        @if (count($resultat['matieres']) === 0)
            <x-ui.empty-state icon="clipboard-document-list" title="Aucune note" description="Aucune note n'est enregistrée pour cet étudiant.">
                @can('create', App\Models\Note::class)
                    <flux:button size="sm" variant="primary" icon="plus" wire:click="$dispatch('note-formulaire', { etudiantId: {{ $etudiant->id }} })">Saisir une note</flux:button>
                @endcan
            </x-ui.empty-state>
        @else
            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Matière</flux:table.column>
                        <flux:table.column align="end">Coef.</flux:table.column>
                        <flux:table.column>Notes</flux:table.column>
                        <flux:table.column align="end">Moyenne</flux:table.column>
                        <flux:table.column class="hidden sm:table-cell">Prise en compte</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($resultat['matieres'] as $matiere)
                            <flux:table.row :key="$matiere['matiere_id']">
                                <flux:table.cell variant="strong">
                                    <flux:link :href="route('matieres.show', $matiere['matiere_id'])" wire:navigate>{{ $matiere['intitule'] }}</flux:link>
                                </flux:table.cell>
                                <flux:table.cell align="end" class="tabular">{{ $matiere['coefficient'] === null ? '—' : number_format($matiere['coefficient'], 2, ',', ' ') }}</flux:table.cell>
                                <flux:table.cell>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($matiere['notes'] as $note)
                                            <span class="inline-flex items-center gap-1">
                                                <x-ui.badge-type-note :type="$note['type']" />
                                                <x-ui.note-valeur :valeur="$note['valeur']" />
                                            </span>
                                        @endforeach
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell align="end">
                                    @if ($matiere['moyenne'] !== null)
                                        <x-ui.note-valeur :valeur="$matiere['moyenne']" />
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell class="hidden sm:table-cell">
                                    @if ($matiere['pris_en_compte'])
                                        <flux:badge size="sm" color="green">Comptée</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="zinc">Sans coefficient : non comptée</flux:badge>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
        @endif
    </section>

    @if ($this->notes->isNotEmpty())
        <section class="app-card mt-6">
            <div class="p-5 pb-3">
                <flux:heading>Détail des notes</flux:heading>
                <flux:text class="text-sm">{{ $this->notes->count() }} note(s) enregistrée(s).</flux:text>
            </div>

            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Matière</flux:table.column>
                        <flux:table.column>Type</flux:table.column>
                        <flux:table.column align="end">Note</flux:table.column>
                        <flux:table.column class="hidden sm:table-cell">Saisie le</flux:table.column>
                        <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->notes as $note)
                            <flux:table.row :key="$note->id">
                                <flux:table.cell>{{ $note->matiere->intitule }}</flux:table.cell>
                                <flux:table.cell><x-ui.badge-type-note :type="$note->type" /></flux:table.cell>
                                <flux:table.cell align="end"><x-ui.note-valeur :valeur="$note->valeur" /></flux:table.cell>
                                <flux:table.cell class="hidden sm:table-cell">{{ $note->created_at?->format('d/m/Y') }}</flux:table.cell>
                                <flux:table.cell align="end">
                                    <div class="flex justify-end gap-1">
                                        @can('update', $note)
                                            <flux:button size="sm" variant="ghost" icon="pencil-square" aria-label="Modifier la note" wire:click="$dispatch('note-formulaire', { noteId: {{ $note->id }} })" />
                                        @endcan
                                        @can('delete', $note)
                                            <flux:button size="sm" variant="ghost" icon="trash" aria-label="Supprimer la note" wire:click="$dispatch('note-suppression', { noteId: {{ $note->id }} })" />
                                        @endcan
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
        </section>
    @endif

    <livewire:pages::notes.form />
</div>
