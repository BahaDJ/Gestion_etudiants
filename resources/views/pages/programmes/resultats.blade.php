<?php

use App\Enums\StatutRegleAcademique;
use App\Models\Programme;
use App\Models\RegleAcademique;
use App\Models\ResultatAcademique;
use App\Services\MoteurResultatsService;
use App\Services\RegleAcademiqueService;
use App\Services\ResultatsAcademiquesService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Résultats d'un programme : aperçu calculé à la volée (version en vigueur, ou simulation avec un brouillon —
 * jamais enregistrée), résultats officiels figés, figeage et recalcul explicite. Tous les calculs :
 * MoteurResultatsService ; écritures : ResultatsAcademiquesService ; droits : ResultatAcademiquePolicy.
 */
new #[Title('Résultats du programme')] class extends Component {
    use WithPagination;

    #[Locked]
    public Programme $programme;

    public string $periode = '';

    /** principale | controle (session de rattrapage : résultats figés à part, la principale est conservée). */
    public string $session = 'principale';

    /** Vide = version en vigueur ; sinon une version (brouillon) de l'année, en simulation. */
    public string $version_id = '';

    #[Locked]
    public ?int $detailEtudiantId = null;

    #[Locked]
    public ?int $recalculId = null;

    public string $motif_recalcul = '';

    public function mount(Programme $programme): void
    {
        Gate::authorize('voirProgramme', [ResultatAcademique::class, $programme]);
        $this->programme = $programme->load(['specialite', 'anneeUniversitaire']);
        $this->periode = app(MoteurResultatsService::class)->periodes($programme)[0];
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function periodes(): array
    {
        return app(MoteurResultatsService::class)->periodes($this->programme);
    }

    /**
     * @return Collection<int, RegleAcademique>
     */
    #[Computed]
    public function versions(): Collection
    {
        if ($this->programme->annee_universitaire_id === null || ! auth()->user()?->can('viewAny', RegleAcademique::class)) {
            return collect();
        }

        return RegleAcademique::query()->where('annee_universitaire_id', $this->programme->annee_universitaire_id)
            ->where('statut', StatutRegleAcademique::Brouillon->value)->orderByDesc('version')->get();
    }

    #[Computed]
    public function enVigueur(): ?RegleAcademique
    {
        return app(RegleAcademiqueService::class)->enVigueur($this->programme);
    }

    #[Computed]
    public function version(): ?RegleAcademique
    {
        return $this->version_id === '' ? $this->enVigueur : $this->versions->firstWhere('id', (int) $this->version_id);
    }

    /**
     * Aperçu de la page affichée seulement (le moteur ne calcule pas toute la cohorte à chaque rendu).
     *
     * @return Illuminate\Contracts\Pagination\LengthAwarePaginator<int, array{etudiant: App\Models\Etudiant, resultat: App\Support\NoeudResultat}>|null
     */
    #[Computed]
    public function apercu(): ?Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $this->version === null ? null : app(ResultatsAcademiquesService::class)->apercuPagine($this->programme, $this->periode, $this->version, $this->session === 'controle' ? 'controle' : 'principale');
    }

    /**
     * Résultats figés des étudiants de la page affichée (l'arbre d'explication est volumineux : jamais toute la cohorte).
     *
     * @return Collection<int, ResultatAcademique>
     */
    #[Computed]
    public function figes(): Collection
    {
        $ids = array_map(fn (array $l) => $l['etudiant']->id, $this->apercu?->items() ?? []);

        if ($this->detailEtudiantId !== null) {
            $ids[] = $this->detailEtudiantId;
        }

        return ResultatAcademique::query()->where('programme_id', $this->programme->id)->where('periode', $this->periode)->whereIn('etudiant_id', $ids)
            ->where('session', $this->session === 'controle' ? 'controle' : 'principale')->where('actif', true)->with('regleAcademique:id,version')->get()->keyBy('etudiant_id');
    }

    /**
     * Arbre d'explication aplati (ligne, profondeur) pour l'étudiant ouvert : figé si disponible, sinon aperçu.
     *
     * @return list<array{noeud: array<string, mixed>, profondeur: int}>
     */
    #[Computed]
    public function detail(): array
    {
        if ($this->detailEtudiantId === null) {
            return [];
        }

        $fige = $this->figes->get($this->detailEtudiantId);
        $arbre = $fige?->detail['arbre'] ?? collect($this->apercu?->items() ?? [])->first(fn (array $l) => $l['etudiant']->id === $this->detailEtudiantId)['resultat']?->toArray();
        $lignes = [];
        $aplatir = function (array $noeud, int $profondeur) use (&$aplatir, &$lignes): void {
            $lignes[] = ['noeud' => $noeud, 'profondeur' => $profondeur];

            foreach ($noeud['enfants'] as $enfant) {
                $aplatir($enfant, $profondeur + 1);
            }
        };

        if (is_array($arbre)) {
            $aplatir($arbre, 0);
        }

        return $lignes;
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['periode', 'version_id', 'session'], true)) {
            $this->detailEtudiantId = null;
            $this->resetPage();
            unset($this->version, $this->apercu, $this->figes, $this->detail);
        }
    }

    public function voirDetail(int $etudiantId): void
    {
        Gate::authorize('voirProgramme', [ResultatAcademique::class, $this->programme]);
        $this->detailEtudiantId = $this->detailEtudiantId === $etudiantId ? null : $etudiantId;
        unset($this->detail);
    }

    public function figer(): void
    {
        Gate::authorize('figer', [ResultatAcademique::class, $this->programme]);
        $nombre = app(ResultatsAcademiquesService::class)->figer($this->programme, $this->periode, $this->session === 'controle' ? 'controle' : 'principale');
        unset($this->figes, $this->detail);
        Flux::toast(variant: 'success', text: "{$nombre} résultat(s) figé(s) pour {$this->periode}.");
    }

    public function ouvrirRecalcul(int $resultatId): void
    {
        $resultat = ResultatAcademique::query()->where('programme_id', $this->programme->id)->findOrFail($resultatId);
        Gate::authorize('recalculer', $resultat);
        $this->resetValidation();
        $this->recalculId = $resultat->id;
        $this->motif_recalcul = (string) $resultat->motif_recalcul;
        Flux::modal('recalcul')->show();
    }

    public function recalculer(): void
    {
        $resultat = ResultatAcademique::query()->where('programme_id', $this->programme->id)->findOrFail((int) $this->recalculId);
        Gate::authorize('recalculer', $resultat);
        app(ResultatsAcademiquesService::class)->recalculer($resultat, $this->motif_recalcul);
        Flux::modal('recalcul')->close();
        $this->recalculId = null;
        unset($this->figes, $this->detail);
        Flux::toast(variant: 'success', text: 'Résultat recalculé ; l\'ancien est conservé dans l\'historique.');
    }
}; ?>

<div>
    <x-ui.page-header title="Résultats · {{ $programme->libelleCourt() }}" description="Moyennes ECUE → UE → semestre → année, calculées uniquement à partir des notes publiées et des règles approuvées." :breadcrumbs="[['label' => 'Programmes', 'href' => route('programmes.index')], ['label' => $programme->libelleCourt(), 'href' => route('programmes.show', $programme)], ['label' => 'Résultats']]">
        @can('figer', [App\Models\ResultatAcademique::class, $programme])
            @if ($this->enVigueur && $version_id === '')
                <x-slot:actions>
                    <flux:button variant="primary" icon="lock-closed" wire:click="figer" wire:confirm="Figer les résultats {{ $periode }} avec la version v{{ $this->enVigueur->version }} ? Les résultats déjà figés ne sont pas modifiés.">Figer {{ $periode }}</flux:button>
                </x-slot:actions>
            @endif
        @endcan
    </x-ui.page-header>

    <div class="app-card app-toolbar mb-6 flex flex-wrap items-end gap-3">
        <flux:select wire:model.live="periode" label="Période" class="max-w-40">
            @foreach ($this->periodes as $p)
                <flux:select.option :value="$p">{{ $p === 'ANNEE' ? 'Année' : $p }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="session" label="Session" class="max-w-48">
            <flux:select.option value="principale">Principale</flux:select.option>
            <flux:select.option value="controle">Contrôle (rattrapage)</flux:select.option>
        </flux:select>
        <flux:select wire:model.live="version_id" label="Règles" class="max-w-sm">
            <flux:select.option value="">{{ $this->enVigueur ? 'En vigueur : v'.$this->enVigueur->version.' · '.$this->enVigueur->libelle : 'Aucune version en vigueur' }}</flux:select.option>
            @foreach ($this->versions as $brouillon)
                <flux:select.option :value="$brouillon->id">Simulation : brouillon v{{ $brouillon->version }} · {{ $brouillon->libelle }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->version === null)
        <flux:callout icon="exclamation-triangle" variant="warning" class="mb-6">
            <flux:callout.heading>Aucune version de règles applicable</flux:callout.heading>
            <flux:callout.text>
                {{ $programme->annee_universitaire_id === null ? 'Ce programme n\'est rattaché à aucune année universitaire.' : 'Aucune version de règles n\'est approuvée pour l\'année '.$programme->anneeUniversitaire?->libelle.'.' }}
                Aucune moyenne n'est calculée sans règles décidées.
                @can('viewAny', App\Models\RegleAcademique::class)
                    <flux:link :href="route('regles-academiques.index')" wire:navigate>Gérer les règles académiques</flux:link>
                @endcan
            </flux:callout.text>
        </flux:callout>
    @elseif ($version_id !== '')
        <flux:callout icon="beaker" variant="secondary" class="mb-6">
            <flux:callout.text>Simulation avec un brouillon : ces valeurs ne sont ni officielles ni enregistrées.</flux:callout.text>
        </flux:callout>
    @endif

    <section class="app-card" aria-label="Résultats {{ $periode }}">
        @if ($this->version !== null && $this->apercu->isEmpty())
            <x-ui.empty-state icon="users" title="Aucun étudiant" description="Aucun étudiant n'est actuellement dans une classe de ce programme." />
        @elseif ($this->version !== null)
            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Étudiant</flux:table.column>
                        <flux:table.column>Calcul</flux:table.column>
                        <flux:table.column align="end">Moyenne</flux:table.column>
                        <flux:table.column>Décision</flux:table.column>
                        <flux:table.column>Officiel</flux:table.column>
                        <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->apercu as $ligne)
                            @php
                                $r = $ligne['resultat'];
                                $fige = $this->figes->get($ligne['etudiant']->id);
                                [$statutLib, $statutCouleur] = App\Support\NoeudResultat::libelle($r->statut);
                                [$decisionLib, $decisionCouleur] = App\Support\NoeudResultat::libelle($r->decision);
                            @endphp
                            <flux:table.row :key="'e'.$ligne['etudiant']->id">
                                <flux:table.cell variant="strong">{{ $ligne['etudiant']->nom }} {{ $ligne['etudiant']->prenom }}</flux:table.cell>
                                <flux:table.cell><flux:badge size="sm" :color="$statutCouleur">{{ $statutLib }}</flux:badge></flux:table.cell>
                                <flux:table.cell align="end" class="tabular font-semibold">{{ $r->publiee !== null ? str_replace('.', ',', $r->publiee) : '—' }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" :color="$decisionCouleur">{{ $decisionLib }}</flux:badge>
                                    @if ($r->mention)
                                        <flux:badge size="sm" color="zinc">{{ $r->mention }}</flux:badge>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell>
                                    @if ($fige)
                                        <span class="tabular">{{ $fige->moyenne !== null ? str_replace('.', ',', rtrim(rtrim($fige->moyenne, '0'), '.')) : '—' }}</span>
                                        <flux:text class="text-xs">v{{ $fige->regleAcademique->version }} · {{ $fige->figee_le->format('d/m/Y') }}</flux:text>
                                        @if ($fige->a_recalculer)
                                            <flux:badge size="sm" color="amber" icon="exclamation-triangle">À recalculer</flux:badge>
                                        @endif
                                    @else
                                        <flux:text class="text-xs">Non figé</flux:text>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell align="end">
                                    <div class="flex justify-end gap-1">
                                        <flux:button size="sm" variant="ghost" icon="information-circle" wire:click="voirDetail({{ $ligne['etudiant']->id }})" :aria-expanded="$detailEtudiantId === $ligne['etudiant']->id ? 'true' : 'false'">Détail</flux:button>
                                        @if ($fige)
                                            @can('recalculer', $fige)
                                                <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="ouvrirRecalcul({{ $fige->id }})">Recalculer</flux:button>
                                            @endcan
                                        @endif
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
            <flux:pagination :paginator="$this->apercu" class="app-card-footer" />
        @endif
    </section>

    @if ($this->detail !== [])
        <section class="app-card mt-6 p-4" aria-labelledby="detail-titre">
            <flux:heading id="detail-titre" size="lg" level="2">
                Explication du calcul {{ $this->figes->has($detailEtudiantId) ? '(résultat figé)' : '(aperçu)' }}
            </flux:heading>
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($this->detail as $ligne)
                    @php
                        $n = $ligne['noeud'];
                        [$sl, $sc] = App\Support\NoeudResultat::libelle($n['statut']);
                    @endphp
                    <li wire:key="d-{{ $loop->index }}" style="padding-inline-start: {{ $ligne['profondeur'] * 1.25 }}rem">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{ $n['code'] }}</span>
                            <span class="text-zinc-500">{{ $n['libelle'] }}</span>
                            <flux:badge size="sm" :color="$sc">{{ $sl }}</flux:badge>
                            @if ($n['moyenne'] !== null)
                                <span class="tabular font-semibold">{{ str_replace('.', ',', $n['moyenne']) }}</span>
                                <span class="text-xs text-zinc-500 tabular">(exact {{ $n['moyenne_exacte'] }})</span>
                            @endif
                            @if ($n['poids'] !== null)
                                <span class="text-xs text-zinc-500">poids {{ str_replace('.', ',', $n['poids']) }} ({{ $n['base_poids'] }})</span>
                            @endif
                            @if ($n['decision'] !== 'non_determinee' || $ligne['profondeur'] === 0)
                                <flux:badge size="sm" :color="App\Support\NoeudResultat::libelle($n['decision'])[1]">{{ App\Support\NoeudResultat::libelle($n['decision'])[0] }}</flux:badge>
                            @endif
                        </div>
                        @foreach ([...$n['explication'], ...$n['manquants']] as $texte)
                            <flux:text class="text-xs">{{ $texte }}</flux:text>
                        @endforeach
                        @if ($n['niveau'] === 'ecue')
                            @foreach ($n['entrees'] as $entree)
                                <flux:text class="text-xs">· {{ $entree['feuille'] }} ({{ $entree['type'] }}) : {{ $entree['valeur'] !== null ? str_replace('.', ',', $entree['valeur']) : $entree['statut'] }}</flux:text>
                            @endforeach
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <flux:modal name="recalcul" class="w-full max-w-lg">
        <form wire:submit="recalculer" class="space-y-4">
            <flux:heading size="lg">Recalculer le résultat</flux:heading>
            <flux:text class="text-sm">Le recalcul utilise la même version de règles que le résultat figé. L'ancien résultat est conservé et la différence est journalisée.</flux:text>
            <flux:textarea wire:model="motif_recalcul" label="Motif" required rows="3" />
            <flux:error name="motif_recalcul" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Recalculer</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
