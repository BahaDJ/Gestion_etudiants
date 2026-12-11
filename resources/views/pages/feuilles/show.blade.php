<?php

use App\Enums\StatutCorrectionNote;
use App\Enums\StatutSaisie;
use App\Models\CorrectionNote;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\JournalAudit;
use App\Models\SaisieNote;
use App\Services\CorrectionNoteService;
use App\Services\FeuilleNotesService;
use App\Services\JournalAuditService;
use App\Services\MoyenneService;
use App\Services\RegleEvaluationService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Feuille de notes : saisie en bloc (enseignant, brouillon), revue et décisions (coordinateur, administrateur),
 * corrections après publication et journal. Chaque action revérifie sa Policy ; les règles sont dans
 * FeuilleNotesService et CorrectionNoteService.
 */
new #[Title('Feuille de notes')] class extends Component {
    #[Locked]
    public int $feuilleId;

    /** @var array<int|string, array{statut: string, valeur: string}> etudiant_id => saisie en cours d'édition */
    public array $saisies = [];

    public string $recherche = '';

    public string $motif = '';

    #[Locked]
    public ?int $saisieACorriger = null;

    public string $statut_propose = 'note';

    public string $valeur_proposee = '';

    public string $motif_correction = '';

    #[Locked]
    public ?int $correctionADecider = null;

    public string $motif_decision = '';

    #[Locked]
    public ?int $ecartEtudiantId = null;

    public string $decision_ecart = 'retirer';

    public string $motif_ecart = '';

    public function mount(FeuilleNotes $feuille): void
    {
        Gate::authorize('view', $feuille);

        $this->feuilleId = $feuille->id;
        $this->chargerSaisies();
    }

    private function chargerSaisies(): void
    {
        $existantes = SaisieNote::query()->where('feuille_notes_id', $this->feuilleId)->get()->keyBy('etudiant_id');
        $this->saisies = [];

        foreach ($this->etudiants as $etudiant) {
            $saisie = $existantes->get($etudiant->id);
            $this->saisies[$etudiant->id] = [
                'statut' => $saisie?->statut->value ?? '',
                'valeur' => $saisie?->valeur === null ? '' : rtrim(rtrim((string) $saisie->valeur, '0'), '.'),
            ];
        }
    }

    #[Computed]
    public function feuille(): FeuilleNotes
    {
        return FeuilleNotes::query()
            ->with(['programmeMatiere.matiere', 'programmeMatiere.regles.composante', 'programmeMatiere.unite.programme.specialite', 'programmeMatiere.unite.programme.anneeUniversitaire', 'auteurSoumission:id,name'])
            ->findOrFail($this->feuilleId);
    }

    /**
     * @return Collection<int, Etudiant>
     */
    #[Computed]
    public function etudiants(): Collection
    {
        return app(FeuilleNotesService::class)->etudiants($this->feuille)->load('classe:id,code');
    }

    /**
     * @return Collection<int, SaisieNote>
     */
    #[Computed]
    public function saisiesEnregistrees(): Collection
    {
        return SaisieNote::query()->where('feuille_notes_id', $this->feuilleId)
            ->with(['etudiant:id,nom,prenom', 'corrections.demandeur:id,name', 'corrections.decideur:id,name'])->get()->keyBy('etudiant_id');
    }

    /**
     * @return Collection<int, CorrectionNote>
     */
    #[Computed]
    public function correctionsEnAttente(): Collection
    {
        if (! auth()->user()->can('voirCorrections', $this->feuille)) {
            return collect();
        }

        return CorrectionNote::query()->where('statut', StatutCorrectionNote::EnAttente->value)
            ->whereHas('saisie', fn ($q) => $q->where('feuille_notes_id', $this->feuilleId))
            ->with('saisie.etudiant:id,nom,prenom', 'demandeur:id,name')->orderBy('id')->get();
    }

    /**
     * @return array{etudiants: int, notes: int, absents: int, dispenses: int, manquantes: int}
     */
    #[Computed]
    public function decompte(): array
    {
        return app(FeuilleNotesService::class)->decompte($this->feuille);
    }

    /**
     * Distribution des notes enregistrées (indicateur de revue, pas une moyenne académique) : moyenne
     * arithmétique par MoyenneService, extrêmes en valeurs exactes.
     *
     * @return array{moyenne: float|null, min: string|null, max: string|null}
     */
    #[Computed]
    public function distribution(): array
    {
        $valeurs = $this->saisiesEnregistrees->where('statut', StatutSaisie::Note)->pluck('valeur')->map(fn ($v) => (string) $v)->values()->all();

        if ($valeurs === []) {
            return ['moyenne' => null, 'min' => null, 'max' => null];
        }

        $tries = collect($valeurs)->sortBy(fn (string $v) => (float) $v)->values();

        return ['moyenne' => app(MoyenneService::class)->moyenneMatiere($valeurs), 'min' => $tries->first(), 'max' => $tries->last()];
    }

    #[Computed]
    public function calculable(): bool
    {
        return app(RegleEvaluationService::class)->estCalculable($this->feuille->programmeMatiere);
    }

    /**
     * @return Collection<int, JournalAudit>
     */
    #[Computed]
    public function journal(): Collection
    {
        return auth()->user()->can('voirCircuit', $this->feuille) ? app(JournalAuditService::class)->pour($this->feuille, 30) : collect();
    }

    public function enregistrer(): void
    {
        $feuille = FeuilleNotes::query()->findOrFail($this->feuilleId);
        Gate::authorize('saisir', $feuille);
        $this->resetValidation();

        app(FeuilleNotesService::class)->enregistrerSaisies($feuille, $this->saisies);

        $this->rafraichir();
        $this->dispatch('feuille-enregistree');
        Flux::toast(variant: 'success', text: 'Brouillon enregistré.');
    }

    public function demanderSoumission(): void
    {
        Gate::authorize('saisir', $this->feuille);
        $this->resetValidation();
        Flux::modal('feuille-soumission')->show();
    }

    public function soumettre(): void
    {
        $feuille = FeuilleNotes::query()->findOrFail($this->feuilleId);
        Gate::authorize('saisir', $feuille);
        $this->resetValidation();
        Flux::modal('feuille-soumission')->close();

        // Le brouillon affiché est d'abord enregistré : on soumet exactement ce que l'enseignant voit.
        app(FeuilleNotesService::class)->enregistrerSaisies($feuille, $this->saisies);
        $this->dispatch('feuille-enregistree');
        app(FeuilleNotesService::class)->soumettre($feuille);

        $this->rafraichir();
        Flux::toast(variant: 'success', text: 'Feuille soumise à la revue.');
    }

    public function prendreEnRevue(): void
    {
        $feuille = FeuilleNotes::query()->findOrFail($this->feuilleId);
        Gate::authorize('reviser', $feuille);
        $this->resetValidation();

        app(FeuilleNotesService::class)->prendreEnRevue($feuille);
        $this->rafraichir();
        Flux::toast(variant: 'success', text: 'Feuille prise en revue.');
    }

    public function demanderRenvoi(): void
    {
        Gate::authorize('reviser', $this->feuille);
        $this->resetValidation();
        $this->motif = '';
        Flux::modal('feuille-renvoi')->show();
    }

    public function renvoyer(): void
    {
        $feuille = FeuilleNotes::query()->findOrFail($this->feuilleId);
        Gate::authorize('reviser', $feuille);
        $this->resetValidation();

        app(FeuilleNotesService::class)->renvoyer($feuille, $this->motif);
        Flux::modal('feuille-renvoi')->close();
        $this->rafraichir();
        Flux::toast(variant: 'success', text: 'Feuille renvoyée à l\'enseignant.');
    }

    public function approuver(): void
    {
        $this->decider('approuver', fn (FeuilleNotes $f) => app(FeuilleNotesService::class)->approuver($f), 'Feuille approuvée.');
    }

    public function publier(): void
    {
        $this->decider('publier', fn (FeuilleNotes $f) => app(FeuilleNotesService::class)->publier($f), 'Notes publiées : elles sont visibles par les étudiants.');
    }

    public function verrouiller(): void
    {
        $this->decider('verrouiller', fn (FeuilleNotes $f) => app(FeuilleNotesService::class)->verrouiller($f), 'Feuille verrouillée.');
    }

    /**
     * @param  \Closure(FeuilleNotes): mixed  $action
     */
    private function decider(string $capacite, \Closure $action, string $message): void
    {
        $feuille = FeuilleNotes::query()->findOrFail($this->feuilleId);
        Gate::authorize($capacite, $feuille);
        $this->resetValidation();
        Flux::modal("feuille-{$capacite}")->close();

        $action($feuille);
        $this->rafraichir();
        Flux::toast(variant: 'success', text: $message);
    }

    public function ouvrirCorrection(int $saisieId): void
    {
        $saisie = SaisieNote::query()->where('feuille_notes_id', $this->feuilleId)->findOrFail($saisieId);
        Gate::authorize('demanderCorrection', $this->feuille);

        $this->resetValidation();
        $this->saisieACorriger = $saisie->id;
        $this->statut_propose = $saisie->statut->value;
        $this->valeur_proposee = $saisie->valeur === null ? '' : rtrim(rtrim((string) $saisie->valeur, '0'), '.');
        $this->motif_correction = '';
        Flux::modal('correction-demande')->show();
    }

    public function demanderCorrection(): void
    {
        $saisie = SaisieNote::query()->where('feuille_notes_id', $this->feuilleId)->findOrFail($this->saisieACorriger);
        Gate::authorize('demanderCorrection', FeuilleNotes::query()->findOrFail($this->feuilleId));
        $this->resetValidation();

        app(CorrectionNoteService::class)->demander($saisie, $this->statut_propose, $this->valeur_proposee === '' ? null : $this->valeur_proposee, $this->motif_correction);

        Flux::modal('correction-demande')->close();
        $this->rafraichir();
        Flux::toast(variant: 'success', text: 'Demande de correction enregistrée.');
    }

    public function ouvrirDecision(int $correctionId): void
    {
        $correction = CorrectionNote::query()->whereHas('saisie', fn ($q) => $q->where('feuille_notes_id', $this->feuilleId))->findOrFail($correctionId);
        Gate::authorize('decider', $correction);

        $this->resetValidation();
        $this->correctionADecider = $correction->id;
        $this->motif_decision = '';
        Flux::modal('correction-decision')->show();
    }

    public function deciderCorrection(bool $approuver): void
    {
        $correction = CorrectionNote::query()->whereHas('saisie', fn ($q) => $q->where('feuille_notes_id', $this->feuilleId))->findOrFail($this->correctionADecider);
        Gate::authorize('decider', $correction);
        $this->resetValidation();

        app(CorrectionNoteService::class)->decider($correction, $approuver, $this->motif_decision);

        Flux::modal('correction-decision')->close();
        $this->rafraichir();
        Flux::toast(variant: 'success', text: $approuver ? 'Correction approuvée : la note officielle est mise à jour.' : 'Correction rejetée.');
    }

    /**
     * @return Collection<int, SaisieNote>
     */
    #[Computed]
    public function horsEffectif(): Collection
    {
        return app(FeuilleNotesService::class)->horsEffectif($this->feuille);
    }

    /**
     * @return Collection<int, array{saisie: SaisieNote, avant: array{classe_id: int|null, inscription_id: int|null}, apres: array{classe_id: int|null, inscription_id: int|null}}>
     */
    #[Computed]
    public function ecarts(): Collection
    {
        return auth()->user()->can('voirCircuit', $this->feuille) ? app(FeuilleNotesService::class)->ecarts($this->feuille) : collect();
    }

    public function ouvrirEcart(int $etudiantId): void
    {
        Gate::authorize('resoudreEcart', $this->feuille);
        $this->resetValidation();
        $this->ecartEtudiantId = $etudiantId;
        $this->decision_ecart = 'retirer';
        $this->motif_ecart = '';
        Flux::modal('feuille-ecart')->show();
    }

    public function resoudreEcart(): void
    {
        $feuille = FeuilleNotes::query()->findOrFail($this->feuilleId);
        Gate::authorize('resoudreEcart', $feuille);
        $this->resetValidation();

        app(FeuilleNotesService::class)->resoudreEcart($feuille, (int) $this->ecartEtudiantId, $this->decision_ecart, $this->motif_ecart);

        Flux::modal('feuille-ecart')->close();
        $this->rafraichir();
        Flux::toast(variant: 'success', text: 'Écart résolu et journalisé.');
    }

    public function retirerHorsEffectif(int $etudiantId): void
    {
        $feuille = FeuilleNotes::query()->findOrFail($this->feuilleId);
        Gate::authorize('saisir', $feuille);
        $this->resetValidation();

        app(FeuilleNotesService::class)->enregistrerSaisies($feuille, [$etudiantId => ['statut' => '', 'valeur' => '']]);
        $this->rafraichir();
        Flux::toast(variant: 'success', text: 'Saisie retirée.');
    }

    private function rafraichir(): void
    {
        unset($this->feuille, $this->saisiesEnregistrees, $this->correctionsEnAttente, $this->decompte, $this->distribution, $this->journal, $this->horsEffectif, $this->ecarts);
        $this->chargerSaisies();
    }
}; ?>

<div>
    @php
        $feuille = $this->feuille;
        $pm = $feuille->programmeMatiere;
        $editable = auth()->user()->can('saisir', $feuille);
        $decompte = $this->decompte;
        $distribution = $this->distribution;
        $recherche = mb_strtolower(trim($recherche));
    @endphp

    <x-ui.page-header
        :title="$feuille->libelle.' · '.$pm->matiere->intitule"
        :description="$pm->unite->programme->libelleCourt().' · '.$pm->unite->code.' (S'.$pm->unite->semestre.')'"
        :breadcrumbs="[['label' => 'Feuilles de notes', 'href' => route('feuilles.index')], ['label' => $feuille->libelle]]"
    >
        <x-slot:actions>
            <x-ui.badge-type-note :type="$feuille->type->value" />
            <flux:badge :color="$feuille->statut->couleur()">{{ $feuille->statut->libelle() }}</flux:badge>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($feuille->motif_renvoi && $feuille->statut === App\Enums\StatutFeuille::Brouillon)
        <flux:callout class="mb-6" icon="arrow-uturn-left" variant="warning">
            <flux:callout.heading>Feuille renvoyée pour correction</flux:callout.heading>
            <flux:callout.text>{{ $feuille->motif_renvoi }}</flux:callout.text>
        </flux:callout>
    @endif

    @error('statut')
        <flux:callout class="mb-6" icon="exclamation-triangle" variant="danger">
            <flux:callout.text>{{ $message }}</flux:callout.text>
        </flux:callout>
    @enderror

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-ui.stat-card label="Étudiants" :value="$decompte['etudiants']" icon="users" />
        <x-ui.stat-card label="Notes" :value="$decompte['notes']" icon="pencil" />
        <x-ui.stat-card label="Absents · dispensés" :value="$decompte['absents'].' · '.$decompte['dispenses']" icon="user-minus" />
        <x-ui.stat-card label="Non saisies" :value="$decompte['manquantes']" icon="exclamation-circle" />
        <x-ui.stat-card label="Moyenne de la feuille" :value="$distribution['moyenne'] === null ? '—' : number_format($distribution['moyenne'], 2, ',', ' ')" :hint="$distribution['moyenne'] === null ? null : 'min '.str_replace('.', ',', (string) $distribution['min']).' · max '.str_replace('.', ',', (string) $distribution['max'])" icon="chart-bar" />
    </div>

    <section class="app-card mt-6 p-5" aria-labelledby="evaluation">
        <flux:heading id="evaluation">Configuration d'évaluation de la matière</flux:heading>
        <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
            @forelse ($pm->regles as $regle)
                <flux:badge size="sm" color="zinc">{{ $regle->composante->libelle }} {{ rtrim(rtrim((string) $regle->poids, '0'), '.') }} %</flux:badge>
            @empty
                <flux:badge size="sm" color="zinc">Aucune pondération</flux:badge>
            @endforelse
            @if ($this->calculable)
                <flux:badge size="sm" color="green" icon="check">Vérifiée</flux:badge>
            @else
                <flux:badge size="sm" color="amber" icon="exclamation-triangle">Non vérifiée</flux:badge>
            @endif
        </div>
        @unless ($this->calculable)
            <flux:text class="mt-2 text-sm">La soumission est impossible tant que l'administration n'a pas vérifié les pondérations (total 100). Aucune pondération n'est supposée par défaut.</flux:text>
        @endunless
    </section>

    <section class="app-card mt-6" aria-labelledby="saisie"
        x-data="{ modifie: false }"
        x-on:input="if ($event.target.closest('[data-saisie]')) modifie = true"
        x-on:change="if ($event.target.closest('[data-saisie]')) modifie = true"
        x-on:feuille-enregistree.window="modifie = false"
        x-init="window.addEventListener('beforeunload', (e) => { if (modifie) { e.preventDefault(); e.returnValue = ''; } })"
        x-on:keydown.enter="if ($event.target.dataset.note !== undefined) { $event.preventDefault(); const champs = [...$root.querySelectorAll('[data-note]')]; champs[champs.indexOf($event.target) + 1]?.focus(); }"
    >
        <div class="app-toolbar flex flex-wrap items-center gap-3">
            <flux:heading id="saisie" size="lg" class="me-auto">Notes</flux:heading>
            <span x-show="modifie" x-cloak class="text-sm text-warning" role="status">Modifications non enregistrées</span>
            <div class="w-full sm:w-64">
                <flux:input wire:model.live.debounce.250ms="recherche" icon="magnifying-glass" placeholder="Rechercher un étudiant" aria-label="Rechercher un étudiant" size="sm" />
            </div>
        </div>

        @if ($this->ecarts->isNotEmpty())
            @php
                $classes = App\Models\Classe::query()->whereIn('id', $this->ecarts->flatMap(fn ($e) => [$e['avant']['classe_id'], $e['apres']['classe_id']])->filter())->pluck('code', 'id');
            @endphp
            <flux:callout class="m-4" icon="exclamation-triangle" variant="danger">
                <flux:callout.heading>Effectif modifié depuis la soumission</flux:callout.heading>
                <flux:callout.text>Approbation et publication sont bloquées tant que chaque écart n'est pas résolu par l'administration académique.</flux:callout.text>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($this->ecarts as $ecart)
                        <li class="flex flex-wrap items-center gap-2" wire:key="ecart-{{ $ecart['saisie']->id }}">
                            <span class="me-auto">
                                {{ $ecart['saisie']->etudiant->nom }} {{ $ecart['saisie']->etudiant->prenom }} :
                                classe {{ $classes[$ecart['avant']['classe_id']] ?? '—' }} → {{ $classes[$ecart['apres']['classe_id']] ?? '—' }}
                                @if ($ecart['avant']['inscription_id'] !== $ecart['apres']['inscription_id'])
                                    · inscription #{{ $ecart['avant']['inscription_id'] ?? '—' }} → #{{ $ecart['apres']['inscription_id'] ?? '—' }}
                                @endif
                            </span>
                            @can('resoudreEcart', $feuille)
                                <flux:button size="xs" wire:click="ouvrirEcart({{ $ecart['saisie']->etudiant_id }})">Résoudre</flux:button>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            </flux:callout>
        @endif

        @if ($this->horsEffectif->isNotEmpty())
            <flux:callout class="m-4" icon="exclamation-triangle" variant="warning">
                <flux:callout.heading>Saisies d'étudiants qui ne suivent plus ce programme</flux:callout.heading>
                <flux:callout.text>Elles bloquent la soumission et l'approbation tant qu'elles ne sont pas retirées.</flux:callout.text>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($this->horsEffectif as $hors)
                        <li class="flex items-center gap-2" wire:key="hors-{{ $hors->id }}">
                            <span class="me-auto">{{ $hors->etudiant->nom }} {{ $hors->etudiant->prenom }} : {{ $hors->statut === App\Enums\StatutSaisie::Note ? str_replace('.', ',', (string) $hors->valeur) : $hors->statut->libelle() }}</span>
                            @if ($editable)
                                <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="retirerHorsEffectif({{ $hors->etudiant_id }})">Retirer</flux:button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </flux:callout>
        @endif

        @if ($this->etudiants->isEmpty())
            <x-ui.empty-state icon="users" title="Aucun étudiant" description="Aucun étudiant ne suit actuellement le programme de cette matière." />
        @else
            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Étudiant</flux:table.column>
                        <flux:table.column class="hidden md:table-cell">Classe</flux:table.column>
                        <flux:table.column>Saisie</flux:table.column>
                        <flux:table.column>Note /20</flux:table.column>
                        @unless ($editable)
                            <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                        @endunless
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->etudiants as $etudiant)
                            @continue($recherche !== '' && ! str_contains(mb_strtolower($etudiant->nom.' '.$etudiant->prenom), $recherche))
                            @php
                                $enregistree = $this->saisiesEnregistrees->get($etudiant->id);
                                $ligne = $saisies[$etudiant->id] ?? ['statut' => '', 'valeur' => ''];
                                $enAttente = auth()->user()->can('voirCorrections', $feuille) ? $enregistree?->corrections->firstWhere('statut', App\Enums\StatutCorrectionNote::EnAttente) : null;
                            @endphp
                            <flux:table.row :key="'etudiant-'.$etudiant->id" data-saisie>
                                <flux:table.cell variant="strong">{{ $etudiant->nom }} {{ $etudiant->prenom }}</flux:table.cell>
                                <flux:table.cell class="hidden md:table-cell">{{ $etudiant->classe?->code }}</flux:table.cell>
                                @if ($editable)
                                    <flux:table.cell>
                                        <flux:select size="sm" wire:model.live="saisies.{{ $etudiant->id }}.statut" aria-label="Saisie de {{ $etudiant->prenom }} {{ $etudiant->nom }}" class="min-w-32">
                                            <flux:select.option value="">Non saisie</flux:select.option>
                                            <flux:select.option value="note">Note</flux:select.option>
                                            <flux:select.option value="absent">Absent</flux:select.option>
                                            <flux:select.option value="dispense">Dispensé</flux:select.option>
                                        </flux:select>
                                        <flux:error name="saisies.{{ $etudiant->id }}.statut" />
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        @if (in_array($ligne['statut'], ['absent', 'dispense'], true))
                                            <span class="text-sm text-zinc-500 dark:text-zinc-400">Sans note</span>
                                        @else
                                            <flux:input size="sm" class="w-24" inputmode="decimal" data-note
                                                wire:model="saisies.{{ $etudiant->id }}.valeur"
                                                aria-label="Note de {{ $etudiant->prenom }} {{ $etudiant->nom }}" placeholder="—" />
                                            <flux:error name="saisies.{{ $etudiant->id }}.valeur" />
                                        @endif
                                    </flux:table.cell>
                                @else
                                    <flux:table.cell>
                                        @if ($enregistree === null)
                                            <flux:badge size="sm" color="amber">Non saisie</flux:badge>
                                        @else
                                            <flux:badge size="sm" :color="$enregistree->statut === App\Enums\StatutSaisie::Note ? 'zinc' : 'sky'">{{ $enregistree->statut->libelle() }}</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell class="tabular">
                                        {{ $enregistree?->valeur === null ? '—' : str_replace('.', ',', (string) $enregistree->valeur) }}
                                        @if ($enAttente)
                                            <flux:badge size="sm" color="amber" class="ms-1">Correction en attente</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell align="end">
                                        @if ($enregistree && ! $enAttente)
                                            @can('demanderCorrection', $feuille)
                                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="ouvrirCorrection({{ $enregistree->id }})">Corriger</flux:button>
                                            @endcan
                                        @endif
                                    </flux:table.cell>
                                @endif
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
        @endif

        <div class="app-card-footer flex flex-wrap items-center justify-end gap-2">
            @if ($editable)
                <flux:text class="me-auto text-sm">Entrée : note suivante. Une ligne « Non saisie » sans note reste à compléter ; absent et dispensé ne sont pas des zéros.</flux:text>
                <flux:button wire:click="enregistrer" icon="check" wire:loading.attr="disabled" wire:target="enregistrer,soumettre">Enregistrer le brouillon</flux:button>
                <flux:button variant="primary" icon="paper-airplane" wire:click="demanderSoumission" wire:loading.attr="disabled" wire:target="enregistrer,soumettre">Soumettre à la revue</flux:button>
            @endif
            @can('reviser', $feuille)
                @if ($feuille->statut === App\Enums\StatutFeuille::Soumise)
                    <flux:button icon="eye" wire:click="prendreEnRevue" wire:loading.attr="disabled">Prendre en revue</flux:button>
                @endif
                <flux:button icon="arrow-uturn-left" wire:click="demanderRenvoi">Renvoyer à l'enseignant</flux:button>
            @endcan
            @can('approuver', $feuille)
                <flux:modal.trigger name="feuille-approuver"><flux:button variant="primary" icon="check-badge">Approuver</flux:button></flux:modal.trigger>
            @endcan
            @can('publier', $feuille)
                <flux:modal.trigger name="feuille-publier"><flux:button variant="primary" icon="megaphone">Publier</flux:button></flux:modal.trigger>
            @endcan
            @can('verrouiller', $feuille)
                <flux:modal.trigger name="feuille-verrouiller"><flux:button icon="lock-closed">Verrouiller</flux:button></flux:modal.trigger>
            @endcan
        </div>
    </section>

    @if ($this->correctionsEnAttente->isNotEmpty())
        <section class="app-card mt-6" aria-labelledby="corrections">
            <div class="app-toolbar"><flux:heading id="corrections" size="lg">Demandes de correction en attente</flux:heading></div>
            <ul class="divide-y divide-line">
                @foreach ($this->correctionsEnAttente as $correction)
                    <li class="flex flex-wrap items-center gap-3 px-5 py-3" wire:key="correction-{{ $correction->id }}">
                        <div class="me-auto min-w-0 text-sm">
                            <div class="font-medium">{{ $correction->saisie->etudiant->nom }} {{ $correction->saisie->etudiant->prenom }} :
                                {{ $correction->statut_avant === App\Enums\StatutSaisie::Note ? str_replace('.', ',', (string) $correction->valeur_avant) : $correction->statut_avant->libelle() }}
                                → {{ $correction->statut_propose === App\Enums\StatutSaisie::Note ? str_replace('.', ',', (string) $correction->valeur_proposee) : $correction->statut_propose->libelle() }}</div>
                            <flux:text class="text-sm">{{ $correction->motif }} — {{ $correction->demandeur?->name ?? 'Compte supprimé' }}, {{ $correction->created_at?->format('d/m/Y H:i') }}</flux:text>
                        </div>
                        @can('decider', $correction)
                            <flux:button size="sm" wire:click="ouvrirDecision({{ $correction->id }})">Décider</flux:button>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @can('voirCircuit', $feuille)
    <section class="app-card mt-6 p-5" aria-labelledby="journal">
        <flux:heading id="journal">Historique</flux:heading>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-zinc-500 dark:text-zinc-400">Soumise</dt><dd>{{ $feuille->soumise_le?->format('d/m/Y H:i') ?? '—' }} {{ $feuille->auteurSoumission ? '· '.$feuille->auteurSoumission->name : '' }}</dd></div>
            <div><dt class="text-zinc-500 dark:text-zinc-400">Approuvée</dt><dd>{{ $feuille->approuvee_le?->format('d/m/Y H:i') ?? '—' }}</dd></div>
            <div><dt class="text-zinc-500 dark:text-zinc-400">Publiée</dt><dd>{{ $feuille->publiee_le?->format('d/m/Y H:i') ?? '—' }}</dd></div>
            <div><dt class="text-zinc-500 dark:text-zinc-400">Verrouillée</dt><dd>{{ $feuille->verrouillee_le?->format('d/m/Y H:i') ?? '—' }}</dd></div>
        </dl>
        <ol class="mt-4 space-y-2 text-sm">
            @forelse ($this->journal as $entree)
                <li class="flex flex-wrap gap-x-2" wire:key="journal-{{ $entree->id }}">
                    <span class="tabular text-zinc-500 dark:text-zinc-400">{{ $entree->created_at->format('d/m/Y H:i') }}</span>
                    <span class="font-medium">{{ $entree->user?->name ?? 'Système' }}</span>
                    <span>
                        @if ($entree->action === 'feuille.statut')
                            {{ App\Enums\StatutFeuille::tryFrom($entree->details['de'] ?? '')?->libelle() }} → {{ App\Enums\StatutFeuille::tryFrom($entree->details['vers'] ?? '')?->libelle() }}
                            @if (filled($entree->details['motif'] ?? null)) — {{ $entree->details['motif'] }} @endif
                        @else
                            {{ match ($entree->action) {
                                'feuille.creee' => 'feuille créée',
                                'feuille.saisies_enregistrees' => 'brouillon enregistré ('.($entree->details['notes'] ?? 0).' note(s), '.($entree->details['manquantes'] ?? 0).' manquante(s))',
                                'feuille.correction_demandee' => 'correction demandée : '.($entree->details['motif'] ?? ''),
                                'feuille.correction_approuvee' => 'correction approuvée : '.($entree->details['avant'] ?? '').' → '.($entree->details['apres'] ?? ''),
                                'feuille.correction_rejetee' => 'correction rejetée',
                                default => $entree->action,
                            } }}
                        @endif
                    </span>
                </li>
            @empty
                <li class="text-zinc-500 dark:text-zinc-400">Aucun événement.</li>
            @endforelse
        </ol>
    </section>
    @endcan

    @if ($editable)
    <x-ui.confirm-modal name="feuille-soumission" title="Soumettre la feuille à la revue ?" confirm-label="Soumettre" wire:click="soumettre">
        Le brouillon affiché est enregistré puis soumis. Vous ne pourrez plus le modifier, sauf s'il vous est renvoyé.
    </x-ui.confirm-modal>
    @endif
    @can('approuver', $feuille)
    <x-ui.confirm-modal name="feuille-approuver" title="Approuver cette feuille ?" confirm-label="Approuver" wire:click="approuver">
        Les notes restent invisibles pour les étudiants jusqu'à la publication.
    </x-ui.confirm-modal>
    @endcan
    @can('publier', $feuille)
    <x-ui.confirm-modal name="feuille-publier" title="Publier les notes ?" confirm-label="Publier" wire:click="publier">
        Les notes deviennent officielles et visibles par les étudiants. Elles ne pourront plus être changées que par une demande de correction.
    </x-ui.confirm-modal>
    @endcan
    @can('verrouiller', $feuille)
    <x-ui.confirm-modal name="feuille-verrouiller" title="Verrouiller la feuille ?" confirm-label="Verrouiller" wire:click="verrouiller">
        Après verrouillage, seule l'administration peut encore demander une correction.
    </x-ui.confirm-modal>
    @endcan

    @can('resoudreEcart', $feuille)
    <flux:modal name="feuille-ecart" class="w-full md:w-md">
        <form wire:submit="resoudreEcart" class="space-y-5">
            <flux:heading size="lg">Résoudre l'écart d'effectif</flux:heading>
            <flux:radio.group wire:model="decision_ecart" label="Décision">
                <flux:radio value="retirer" label="Retirer la saisie de cette feuille" description="L'étudiant ne recevra pas de note par cette feuille." />
                <flux:radio value="confirmer" label="Confirmer le nouveau contexte" description="Possible seulement si l'étudiant suit toujours le programme de la matière." />
            </flux:radio.group>
            <flux:error name="decision_ecart" />
            <flux:textarea wire:model="motif_ecart" label="Motif (journalisé avec l'ancien et le nouveau contexte)" rows="3" required />
            <flux:text class="text-sm">Une feuille approuvée repasse en revue et doit être approuvée de nouveau.</flux:text>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="resoudreEcart">Résoudre</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan

    @can('reviser', $feuille)
    <flux:modal name="feuille-renvoi" class="w-full md:w-md">
        <form wire:submit="renvoyer" class="space-y-5">
            <flux:heading size="lg">Renvoyer à l'enseignant</flux:heading>
            <flux:textarea wire:model="motif" label="Motif (visible par l'enseignant)" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="renvoyer">Renvoyer</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan

    @can('demanderCorrection', $feuille)
    <flux:modal name="correction-demande" class="w-full md:w-md">
        <form wire:submit="demanderCorrection" class="space-y-5">
            <flux:heading size="lg">Demander une correction</flux:heading>
            <flux:text class="text-sm">La note publiée reste inchangée jusqu'à la décision de l'administration ; la valeur d'origine est conservée.</flux:text>
            <flux:select wire:model.live="statut_propose" label="Nouvelle saisie">
                <flux:select.option value="note">Note</flux:select.option>
                <flux:select.option value="absent">Absent</flux:select.option>
                <flux:select.option value="dispense">Dispensé</flux:select.option>
            </flux:select>
            @if ($statut_propose === 'note')
                <flux:input wire:model="valeur_proposee" label="Nouvelle note /20" inputmode="decimal" required />
            @endif
            <flux:textarea wire:model="motif_correction" label="Motif" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="demanderCorrection">Envoyer la demande</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan

    @can('notes.valider')
    <flux:modal name="correction-decision" class="w-full md:w-md">
        <div class="space-y-5">
            <flux:heading size="lg">Décider de la correction</flux:heading>
            <flux:textarea wire:model="motif_decision" label="Motif de la décision (obligatoire pour un rejet)" rows="3" />
            <div class="flex justify-end gap-2">
                <flux:button variant="ghost" wire:click="deciderCorrection(false)" wire:loading.attr="disabled">Rejeter</flux:button>
                <flux:button variant="primary" wire:click="deciderCorrection(true)" wire:loading.attr="disabled">Approuver la correction</flux:button>
            </div>
        </div>
    </flux:modal>
    @endcan
</div>
