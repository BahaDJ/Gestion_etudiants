<?php

use App\Enums\StatutCapitalisation;
use App\Models\DecisionProgression;
use App\Models\Etudiant;
use App\Models\Programme;
use App\Models\ResultatAcademique;
use App\Models\UeCapitalisee;
use App\Models\UniteEnseignement;
use App\Services\CapitalisationService;
use App\Services\EtudiantService;
use App\Services\ProgressionService;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Progression d'un programme : crédits et statut évalués à partir des seuls résultats officiels et des règles
 * approuvées (ProgressionService), confirmation administrative motivée (jamais une inscription), capitalisations
 * d'UE (proposition, décision par un autre compte, révocation). Droits : DecisionProgressionPolicy, UeCapitaliseePolicy.
 * Paginée : seule la page affichée est évaluée (le coût d'une évaluation croît avec le nombre d'étudiants).
 */
new #[Title('Progression')] class extends Component {
    use WithPagination;

    public const PAR_PAGE = 25;

    #[Url(as: 'q')]
    public string $recherche = '';

    #[Locked]
    public Programme $programme;

    #[Locked]
    public ?int $etudiantId = null;

    public string $decision = '';

    public string $motif = '';

    /** Proposition de capitalisation : "resultatId-uniteId". */
    public string $candidate = '';

    public string $ue_reconnue_id = '';

    #[Locked]
    public ?array $action = null;

    public function mount(Programme $programme): void
    {
        Gate::authorize('voirProgramme', [DecisionProgression::class, $programme]);
        $this->programme = $programme;
    }

    public function updatedRecherche(): void
    {
        $this->resetPage();
    }

    /**
     * @return Builder<Etudiant>
     */
    private function cohorte(): Builder
    {
        return Etudiant::query()->whereHas('classe', fn ($q) => $q->where('programme_id', $this->programme->id));
    }

    /**
     * @return LengthAwarePaginator<int, Etudiant>
     */
    #[Computed]
    public function etudiants(): LengthAwarePaginator
    {
        return $this->cohorte()
            ->when(trim($this->recherche) !== '', fn (Builder $q) => app(EtudiantService::class)->appliquerRecherche($q, $this->recherche))
            ->orderBy('nom')->orderBy('prenom')->orderBy('id')->paginate(self::PAR_PAGE);
    }

    /**
     * Évaluations de la page affichée seulement.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function evaluations(): array
    {
        $evaluations = [];

        foreach ($this->etudiants->items() as $e) {
            $evaluations[$e->id] = app(ProgressionService::class)->evaluer($e, $this->programme);
        }

        return $evaluations;
    }

    /** Étudiant ouvert : cherché dans la cohorte du programme (indépendamment de la page affichée). */
    #[Computed]
    public function etudiant(): ?Etudiant
    {
        return $this->etudiantId === null ? null : $this->cohorte()->find($this->etudiantId);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function evaluation(): ?array
    {
        return $this->etudiant ? ($this->evaluations[$this->etudiant->id] ?? app(ProgressionService::class)->evaluer($this->etudiant, $this->programme)) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function candidates(): array
    {
        return $this->etudiant ? app(CapitalisationService::class)->candidates($this->etudiant) : [];
    }

    /**
     * Propositions en attente du programme (file de travail) et historique de l'étudiant ouvert : jamais tout l'historique.
     *
     * @return Collection<int, UeCapitalisee>
     */
    #[Computed]
    public function capitalisations(): Collection
    {
        return UeCapitalisee::query()->with(['etudiant:id,nom,prenom', 'ueReconnue:id,code'])
            ->whereHas('ueReconnue', fn ($q) => $q->where('programme_id', $this->programme->id))
            ->where(fn ($q) => $q->where('statut', StatutCapitalisation::Proposee->value)->orWhere('etudiant_id', $this->etudiantId ?? 0))
            ->orderByDesc('id')->get();
    }

    /**
     * @return Collection<int, UniteEnseignement>
     */
    #[Computed]
    public function unites(): Collection
    {
        return UniteEnseignement::query()->where('programme_id', $this->programme->id)->orderBy('semestre')->orderBy('code')->get();
    }

    public function ouvrir(int $id): void
    {
        $this->etudiantId = $this->cohorte()->whereKey($id)->value('id');
        unset($this->etudiant, $this->evaluation, $this->candidates, $this->capitalisations);
        $this->decision = in_array($this->evaluation['statut'] ?? null, [ProgressionService::ADMIS, ProgressionService::REDOUBLEMENT], true) ? $this->evaluation['statut'] : '';
        $this->reset('motif', 'candidate', 'ue_reconnue_id');
    }

    public function confirmer(): void
    {
        $this->resetErrorBag();
        Gate::authorize('confirmer', DecisionProgression::class);
        app(ProgressionService::class)->confirmer($this->etudiant ?? abort(404), $this->programme, $this->decision, $this->motif);
        $this->motif = '';
        unset($this->evaluations, $this->evaluation);
        Flux::toast(variant: 'success', text: 'Décision de progression confirmée (aucune inscription n\'est créée).');
    }

    public function proposer(): void
    {
        $this->resetErrorBag();
        Gate::authorize('create', UeCapitalisee::class);
        [$resultatId, $uniteId] = array_map('intval', explode('-', $this->candidate.'-0'));
        $etudiant = $this->etudiant ?? abort(404);
        $source = ResultatAcademique::query()->where('etudiant_id', $etudiant->id)->findOrFail($resultatId);
        $cible = $this->unites->firstWhere('id', (int) $this->ue_reconnue_id) ?? abort(422);
        app(CapitalisationService::class)->proposer($etudiant, $source, $uniteId, $cible, $this->motif);
        $this->reset('motif', 'candidate', 'ue_reconnue_id');
        unset($this->candidates, $this->capitalisations);
        Flux::toast(variant: 'success', text: 'Capitalisation proposée : elle doit être approuvée par un autre compte.');
    }

    public function approuver(int $id): void
    {
        $capitalisation = $this->capitalisations->firstWhere('id', $id) ?? abort(404);
        Gate::authorize('decider', $capitalisation);
        app(CapitalisationService::class)->decider($capitalisation, true);
        unset($this->capitalisations, $this->evaluations);
        Flux::toast(variant: 'success', text: 'Capitalisation approuvée ; les résultats figés concernés sont signalés « à recalculer ».');
    }

    public function ouvrirAction(int $id, string $type): void
    {
        $this->action = ['id' => $id, 'type' => $type === 'revoquer' ? 'revoquer' : 'rejeter'];
        $this->motif = '';
        Flux::modal('action')->show();
    }

    public function appliquer(): void
    {
        $this->resetErrorBag();
        $capitalisation = $this->capitalisations->firstWhere('id', $this->action['id'] ?? 0) ?? abort(404);
        $service = app(CapitalisationService::class);

        if ($this->action['type'] === 'revoquer') {
            Gate::authorize('revoquer', $capitalisation);
            $service->revoquer($capitalisation, $this->motif);
        } else {
            Gate::authorize('decider', $capitalisation);
            $service->decider($capitalisation, false, $this->motif);
        }

        $this->action = null;
        unset($this->capitalisations, $this->evaluations);
        Flux::modal('action')->close();
        Flux::toast(variant: 'success', text: 'Décision enregistrée.');
    }
}; ?>

<div>
    @php
        $statuts = ['admis' => ['Admis(e)', 'green'], 'redoublement' => ['Redoublement', 'red'], 'controle_en_attente' => ['Contrôle en attente', 'sky'], 'decision_en_attente' => ['Décision en attente', 'amber'], 'indetermine' => ['Indéterminé', 'zinc']];
    @endphp
    <x-ui.page-header title="Progression · {{ $programme->libelleCourt() }}" description="Crédits et passage évalués à partir des résultats officiels et des règles approuvées. La confirmation est administrative ; elle n'inscrit pas l'étudiant." :breadcrumbs="[['label' => 'Programmes', 'href' => route('programmes.index')], ['label' => $programme->libelleCourt(), 'href' => route('programmes.show', $programme)], ['label' => 'Progression']]" />

    <div class="app-card app-toolbar mb-4">
        <flux:input wire:model.live.debounce.400ms="recherche" icon="magnifying-glass" placeholder="Rechercher un étudiant (nom, prénom, e-mail, classe)" aria-label="Rechercher un étudiant" class="max-w-md" />
    </div>

    <section class="app-card mb-6" aria-label="Étudiants">
        @if ($this->etudiants->isEmpty())
            <x-ui.empty-state icon="users" title="Aucun étudiant" :description="trim($recherche) !== '' ? 'Aucun étudiant ne correspond à cette recherche.' : 'Aucun étudiant n\'est actuellement dans une classe de ce programme.'" />
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Étudiant</flux:table.column>
                    <flux:table.column align="end">Crédits obtenus / tentés</flux:table.column>
                    <flux:table.column>Évaluation</flux:table.column>
                    <flux:table.column>Décision confirmée</flux:table.column>
                    <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->etudiants as $e)
                        @php
                            $ev = $this->evaluations[$e->id];
                            $t = $ev['credits']['totaux'];
                        @endphp
                        <flux:table.row :key="'e'.$e->id">
                            <flux:table.cell variant="strong">{{ $e->nom }} {{ $e->prenom }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular">{{ $t['acquis'] + $t['capitalises'] }} / {{ $t['tentes'] }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$statuts[$ev['statut']][1]">{{ $statuts[$ev['statut']][0] }}</flux:badge>
                                <flux:text class="text-xs">{{ implode(' ', $ev['raisons']) }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell>
                                {{ $ev['decision'] ? $statuts[$ev['decision']->decision][0] : '—' }}
                                @if ($ev['decision'] && $ev['decision']->decision !== $ev['statut'])
                                    {{-- Décision confirmée différente de l'évaluation actuelle (dérogation, ou résultats modifiés depuis). --}}
                                    <flux:badge size="sm" color="amber" icon="exclamation-triangle">Diffère de l'évaluation</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end"><flux:button size="sm" variant="ghost" wire:click="ouvrir({{ $e->id }})">Détail</flux:button></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
            <flux:pagination :paginator="$this->etudiants" class="app-card-footer" />
        @endif
    </section>

    @if ($this->etudiant && $this->evaluation)
        @php $ev = $this->evaluation; @endphp
        <section class="app-card mb-6 space-y-4 p-4" aria-labelledby="detail-titre">
            <flux:heading id="detail-titre" size="lg" level="2">{{ $this->etudiant->nom }} {{ $this->etudiant->prenom }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>UE</flux:table.column>
                    <flux:table.column align="end">Crédits</flux:table.column>
                    <flux:table.column>Statut</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($ev['credits']['lignes'] as $l)
                        <flux:table.row :key="'l'.$loop->index">
                            <flux:table.cell>S{{ $l['semestre'] }} · {{ $l['code'] }} {{ $l['optionnelle'] ? '(option)' : '' }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular">{{ $l['credits'] ?? '—' }}</flux:table.cell>
                            <flux:table.cell><flux:text class="text-sm">{{ $l['raison'] }}</flux:text></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
            @if ($ev['credits']['semestres_manquants'] !== [])
                <flux:text class="text-sm">Semestres sans résultat officiel : {{ implode(', ', array_map(fn ($n) => 'S'.$n, $ev['credits']['semestres_manquants'])) }}.</flux:text>
            @endif
            @foreach ($ev['obligations'] as $o)
                <flux:text class="text-sm text-amber-700 dark:text-amber-400">{{ $o }}</flux:text>
            @endforeach

            @can('confirmer', App\Models\DecisionProgression::class)
                <form wire:submit="confirmer" class="flex flex-wrap items-end gap-3">
                    <flux:select wire:model="decision" label="Décision" class="max-w-48" required>
                        <flux:select.option value="">—</flux:select.option>
                        <flux:select.option value="admis">Admis(e)</flux:select.option>
                        <flux:select.option value="redoublement">Redoublement</flux:select.option>
                    </flux:select>
                    <flux:input wire:model="motif" label="Motif (obligatoire en cas de dérogation)" class="min-w-72 flex-1" />
                    <flux:button type="submit" variant="primary">Confirmer</flux:button>
                </form>
                <flux:error name="motif" />
                <flux:error name="decision" />
            @endcan

            @can('create', App\Models\UeCapitalisee::class)
                @if ($this->candidates !== [])
                    <form wire:submit="proposer" class="space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                        <flux:heading size="md" level="3">Proposer une capitalisation</flux:heading>
                        <div class="flex flex-wrap items-end gap-3">
                            <flux:select wire:model="candidate" label="UE acquise (résultat officiel)" class="max-w-md" required>
                                <flux:select.option value="">—</flux:select.option>
                                @foreach ($this->candidates as $c)
                                    <flux:select.option :value="$c['resultat']->id.'-'.$c['unite']->id" :disabled="$c['eligible'] !== true">
                                        {{ $c['ue']['code'] }} · {{ str_replace('.', ',', (string) $c['ue']['moyenne']) }} ({{ $c['resultat']->periode }}) — {{ $c['raison'] }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:select wire:model="ue_reconnue_id" label="UE reconnue (programme actuel)" class="max-w-xs" required>
                                <flux:select.option value="">—</flux:select.option>
                                @foreach ($this->unites as $u)
                                    <flux:select.option :value="$u->id">S{{ $u->semestre }} · {{ $u->code }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <flux:input wire:model="motif" label="Justification (équivalence décidée, référence de la décision)" required />
                        <flux:error name="resultat" />
                        <flux:error name="ue_reconnue_id" />
                        <flux:button type="submit">Proposer</flux:button>
                    </form>
                @endif
            @endcan
        </section>
    @endif

    <section class="app-card" aria-labelledby="cap-titre">
        <flux:heading id="cap-titre" size="lg" level="2" class="p-4">Capitalisations : propositions en attente{{ $this->etudiant ? ' et historique de '.$this->etudiant->prenom.' '.$this->etudiant->nom : '' }}</flux:heading>
        @if ($this->capitalisations->isEmpty())
            <x-ui.empty-state icon="archive-box" title="Aucune capitalisation à afficher" description="Aucune proposition en attente. Ouvrez le détail d'un étudiant pour voir son historique ; une capitalisation est toujours proposée puis approuvée explicitement." />
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Étudiant</flux:table.column>
                    <flux:table.column>Origine</flux:table.column>
                    <flux:table.column>Reconnue pour</flux:table.column>
                    <flux:table.column>Statut</flux:table.column>
                    <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->capitalisations as $c)
                        <flux:table.row :key="'c'.$c->id">
                            <flux:table.cell>{{ $c->etudiant->nom }} {{ $c->etudiant->prenom }}</flux:table.cell>
                            <flux:table.cell>{{ $c->code_ue }} · {{ str_replace('.', ',', rtrim(rtrim((string) $c->moyenne, '0'), '.')) }} · {{ $c->credits ?? '—' }} cr.
                                <flux:text class="text-xs">{{ $c->motif }}</flux:text></flux:table.cell>
                            <flux:table.cell>{{ $c->ueReconnue->code }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$c->statut->couleur()">{{ $c->statut->libelle() }}</flux:badge></flux:table.cell>
                            <flux:table.cell align="end">
                                @can('decider', $c)
                                    <flux:button size="xs" variant="ghost" icon="check" wire:click="approuver({{ $c->id }})" wire:confirm="Approuver cette capitalisation ? Les résultats figés concernés seront signalés « à recalculer ».">Approuver</flux:button>
                                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="ouvrirAction({{ $c->id }}, 'rejeter')">Rejeter</flux:button>
                                @endcan
                                @can('revoquer', $c)
                                    <flux:button size="xs" variant="ghost" wire:click="ouvrirAction({{ $c->id }}, 'revoquer')">Révoquer</flux:button>
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </section>

    @if (auth()->user()?->aPermission(App\Enums\Permission::NotesValider))
    <flux:modal name="action" class="w-full max-w-lg">
        <form wire:submit="appliquer" class="space-y-4">
            <flux:heading size="lg">{{ ($action['type'] ?? '') === 'revoquer' ? 'Révoquer la capitalisation' : 'Rejeter la proposition' }}</flux:heading>
            <flux:textarea wire:model="motif" label="Motif (journalisé)" required rows="3" />
            <flux:error name="motif_decision" />
            <flux:error name="motif_revocation" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Fermer</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Confirmer</flux:button>
            </div>
        </form>
    </flux:modal>
    @endif
</div>
