<?php

use App\Enums\StatutFeuille;
use App\Enums\StatutSessionControle;
use App\Enums\TypeNote;
use App\Models\FeuilleNotes;
use App\Models\ProgrammeMatiere;
use App\Models\SessionControle;
use App\Services\FeuilleNotesService;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Feuilles de notes visibles par le compte (FeuilleNotesService::visiblesPour) et, pour un enseignant,
 * ses matières en cours avec la création d'une feuille.
 */
new #[Title('Feuilles de notes')] class extends Component {
    use WithPagination;

    #[Url(as: 'statut')]
    public string $filtreStatut = '';

    #[Url(as: 'q')]
    public string $recherche = '';

    /** Filtre par matière de programme (liens « Feuilles de notes » de Mes affectations) ; borné à visiblesPour. */
    #[Url(as: 'matiere')]
    public ?int $filtreMatiere = null;

    /** Feuilles de contrôle (rattrapage) seulement. */
    #[Url(as: 'controle')]
    public bool $filtreControle = false;

    public ?int $programmeMatiereId = null;

    public string $type = 'DS';

    public string $libelle = '';

    /** Vide = session principale ; sinon une session de contrôle en phase d'examens (feuille de rattrapage). */
    public string $session_controle_id = '';

    /** @var array<int, string> Sessions de contrôle en examens pour la matière choisie : id → libellé. */
    #[Locked]
    public array $sessionsControle = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', FeuilleNotes::class);
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['filtreStatut', 'recherche', 'filtreMatiere', 'filtreControle'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function feuilles(): LengthAwarePaginator
    {
        $statut = StatutFeuille::tryFrom($this->filtreStatut);
        $recherche = trim($this->recherche);

        return app(FeuilleNotesService::class)->visiblesPour(auth()->user())
            ->with(['programmeMatiere.matiere:id,intitule', 'programmeMatiere.unite.programme.specialite', 'programmeMatiere.unite.programme.anneeUniversitaire'])
            ->withCount('saisies')
            ->when($statut, fn ($q) => $q->where('statut', $statut->value))
            // « À corriger » : brouillon renvoyé par la revue (motif de renvoi présent).
            ->when($this->filtreStatut === 'a_corriger', fn ($q) => $q->where('statut', StatutFeuille::Brouillon->value)->whereNotNull('motif_renvoi'))
            ->when($this->filtreMatiere !== null, fn ($q) => $q->where('programme_matiere_id', $this->filtreMatiere))
            ->when($this->filtreControle, fn ($q) => $q->whereNotNull('session_controle_id'))
            ->when($recherche !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('libelle', 'ilike', '%'.addcslashes($recherche, '%_\\').'%')
                ->orWhereHas('programmeMatiere.matiere', fn ($m) => $m->where('intitule', 'ilike', '%'.addcslashes($recherche, '%_\\').'%'))))
            ->orderByRaw("CASE statut WHEN 'soumise' THEN 0 WHEN 'en_revue' THEN 1 WHEN 'approuvee' THEN 2 WHEN 'brouillon' THEN 3 ELSE 4 END")
            ->orderByDesc('updated_at')
            ->paginate(15);
    }

    /**
     * Matières en cours de l'enseignant connecté, avec leurs feuilles.
     *
     * @return Collection<int, ProgrammeMatiere>
     */
    #[Computed]
    public function mesMatieres(): Collection
    {
        $ids = app(FeuilleNotesService::class)->matieresEnseignees(auth()->user());

        return ProgrammeMatiere::query()->whereIn('id', $ids)
            ->with(['matiere:id,intitule', 'unite.programme.specialite', 'unite.programme.anneeUniversitaire'])
            ->withCount('notes')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function compteurs(): array
    {
        return app(FeuilleNotesService::class)->visiblesPour(auth()->user())
            ->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut')->map(fn ($t) => (int) $t)->all();
    }

    /**
     * Sessions de contrôle en phase d'examens de mes matières, avec inscrits et feuille existante.
     *
     * @return list<array{session: SessionControle, matiere: ProgrammeMatiere, inscrits: int, feuille: FeuilleNotes|null}>
     */
    #[Computed]
    public function controles(): array
    {
        return auth()->user()?->can('notes.saisir_siennes') ? app(App\Services\EspaceEnseignantService::class)->controles(auth()->user()) : [];
    }

    public function retirerFiltreMatiere(): void
    {
        $this->filtreMatiere = null;
        $this->resetPage();
    }

    /** Création d'une feuille de contrôle : type EXAMEN et session présélectionnés (le service revérifie tout). */
    public function ouvrirCreationControle(int $programmeMatiereId, int $sessionId): void
    {
        $this->ouvrirCreation($programmeMatiereId);

        if (array_key_exists($sessionId, $this->sessionsControle)) {
            $this->type = TypeNote::EXAMEN->value;
            $this->session_controle_id = (string) $sessionId;
            $this->libelle = 'Contrôle — '.$this->sessionsControle[$sessionId];
        }
    }

    public function ouvrirCreation(int $programmeMatiereId): void
    {
        Gate::authorize('create', [FeuilleNotes::class, ProgrammeMatiere::query()->findOrFail($programmeMatiereId)]);

        $this->resetValidation();
        $this->programmeMatiereId = $programmeMatiereId;
        $this->type = 'DS';
        $this->libelle = '';
        $this->session_controle_id = '';
        $unite = ProgrammeMatiere::query()->with('unite')->findOrFail($programmeMatiereId)->unite;
        $this->sessionsControle = SessionControle::query()->where('programme_id', $unite->programme_id)->where('semestre', $unite->semestre)
            ->where('statut', StatutSessionControle::Examens->value)->pluck('libelle', 'id')->all();
        Flux::modal('feuille-creation')->show();
    }

    public function creer(): void
    {
        $pm = ProgrammeMatiere::query()->with('unite.programme')->findOrFail($this->programmeMatiereId);
        Gate::authorize('create', [FeuilleNotes::class, $pm]);

        $this->validate(
            ['type' => ['required', Rule::enum(TypeNote::class)], 'libelle' => ['required', 'string', 'max:100']],
            ['libelle.required' => 'Le libellé est obligatoire.', 'libelle.max' => '100 caractères au plus.'],
        );

        $session = $this->session_controle_id === '' ? null : SessionControle::query()->findOrFail((int) $this->session_controle_id);
        $feuille = app(FeuilleNotesService::class)->creer($pm, TypeNote::from($this->type), $this->libelle, $session);

        Flux::modal('feuille-creation')->close();
        $this->redirectRoute('feuilles.show', $feuille, navigate: true);
    }
}; ?>

<div>
    <x-ui.page-header title="Feuilles de notes" description="Saisie, soumission, revue, approbation et publication des évaluations." />

    @php
        $compteurs = $this->compteurs;
    @endphp

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card label="Brouillons" :value="$compteurs['brouillon'] ?? 0" icon="pencil-square" />
        <x-ui.stat-card label="À revoir (soumises, en revue)" :value="($compteurs['soumise'] ?? 0) + ($compteurs['en_revue'] ?? 0)" icon="eye" />
        <x-ui.stat-card label="Approuvées, à publier" :value="$compteurs['approuvee'] ?? 0" icon="check-badge" />
        <x-ui.stat-card label="Publiées ou verrouillées" :value="($compteurs['publiee'] ?? 0) + ($compteurs['verrouillee'] ?? 0)" icon="megaphone" />
    </div>

    @if ($this->controles !== [])
        <section class="app-card mt-6" aria-labelledby="mes-controles">
            <div class="app-toolbar">
                <flux:heading id="mes-controles" size="lg">Sessions de contrôle en cours</flux:heading>
                <flux:text class="text-sm">Rattrapage de vos matières : la feuille de contrôle ne contient que les étudiants inscrits ; une seule feuille par élément et par session.</flux:text>
            </div>
            <ul class="divide-y divide-line">
                @foreach ($this->controles as $c)
                    <li class="flex flex-wrap items-center gap-3 px-5 py-3" wire:key="ctrl-{{ $c['session']->id }}-{{ $c['matiere']->id }}">
                        <div class="me-auto min-w-0">
                            <div class="font-medium">{{ $c['matiere']->matiere->intitule }} <flux:badge size="sm" color="violet">Contrôle</flux:badge></div>
                            <flux:text class="text-sm">{{ $c['session']->libelle }} · {{ $c['inscrits'] }} inscrit(s)</flux:text>
                        </div>
                        @if ($c['feuille'])
                            <flux:badge size="sm" :color="$c['feuille']->statut->couleur()">{{ $c['feuille']->statut->libelle() }}</flux:badge>
                            <flux:button size="sm" :href="route('feuilles.show', $c['feuille'])" wire:navigate>Ouvrir la feuille</flux:button>
                        @else
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="ouvrirCreationControle({{ $c['matiere']->id }}, {{ $c['session']->id }})">Créer la feuille de contrôle</flux:button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @can('notes.saisir_siennes')
        <section class="app-card mt-6" aria-labelledby="mes-matieres">
            <div class="app-toolbar">
                <flux:heading id="mes-matieres" size="lg">Mes matières en cours</flux:heading>
                <flux:text class="text-sm">Créez une feuille par évaluation (ex. « DS 1 », « Examen principal »), saisissez les notes puis soumettez-la à la revue.</flux:text>
            </div>
            @if ($this->mesMatieres->isEmpty())
                <x-ui.empty-state icon="book-open" title="Aucune matière en cours" description="Aucune affectation en cours n'est liée à votre fiche enseignant." />
            @else
                <ul class="divide-y divide-line">
                    @foreach ($this->mesMatieres as $pm)
                        <li class="flex flex-wrap items-center gap-3 px-5 py-3" wire:key="pm-{{ $pm->id }}">
                            <div class="me-auto min-w-0">
                                <div class="font-medium">{{ $pm->matiere->intitule }}</div>
                                <flux:text class="text-sm">{{ $pm->unite->programme->libelleCourt() }} · {{ $pm->unite->code }} · S{{ $pm->unite->semestre }}</flux:text>
                            </div>
                            <flux:button size="sm" icon="plus" wire:click="ouvrirCreation({{ $pm->id }})">Nouvelle feuille</flux:button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endcan

    <section class="app-card mt-6">
        <div class="app-toolbar flex flex-wrap items-end gap-3">
            <div class="min-w-48 flex-1">
                <flux:input wire:model.live.debounce.300ms="recherche" icon="magnifying-glass" placeholder="Matière ou libellé" aria-label="Rechercher" />
            </div>
            <flux:checkbox wire:model.live="filtreControle" label="Contrôle uniquement" />
            @if ($filtreMatiere !== null)
                <flux:badge color="sky" class="self-center">
                    Matière filtrée
                    <flux:badge.close wire:click="retirerFiltreMatiere" aria-label="Retirer le filtre de matière" />
                </flux:badge>
            @endif
            <flux:select wire:model.live="filtreStatut" class="max-w-52" aria-label="Filtrer par statut">
                <flux:select.option value="">Tous les statuts</flux:select.option>
                <flux:select.option value="a_corriger">À corriger (renvoyées par la revue)</flux:select.option>
                @foreach (App\Enums\StatutFeuille::cases() as $statut)
                    <flux:select.option :value="$statut->value">{{ $statut->libelle() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div wire:loading.class="opacity-60" wire:target="recherche,filtreStatut,gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->feuilles->isEmpty())
                <x-ui.empty-state icon="clipboard-document-list" title="Aucune feuille" description="Aucune feuille de notes ne correspond à ces critères." />
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Évaluation</flux:table.column>
                            <flux:table.column>Matière</flux:table.column>
                            <flux:table.column class="hidden lg:table-cell">Programme</flux:table.column>
                            <flux:table.column align="end" class="hidden sm:table-cell">Saisies</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">Soumise le</flux:table.column>
                            <flux:table.column>Statut</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->feuilles as $feuille)
                                <flux:table.row :key="$feuille->id">
                                    <flux:table.cell variant="strong">
                                        <flux:link :href="route('feuilles.show', $feuille)" wire:navigate>{{ $feuille->libelle }}</flux:link>
                                        <x-ui.badge-type-note :type="$feuille->type->value" />
                                        @if ($feuille->session_controle_id !== null)
                                            <flux:badge size="sm" color="violet">Contrôle</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $feuille->programmeMatiere->matiere->intitule }}</flux:table.cell>
                                    <flux:table.cell class="hidden lg:table-cell">{{ $feuille->programmeMatiere->unite->programme->libelleCourt() }}</flux:table.cell>
                                    <flux:table.cell align="end" class="hidden tabular sm:table-cell">{{ $feuille->saisies_count }}</flux:table.cell>
                                    <flux:table.cell class="hidden tabular md:table-cell">{{ $feuille->soumise_le?->format('d/m/Y') ?? '—' }}</flux:table.cell>
                                    <flux:table.cell>
                                        <flux:badge size="sm" :color="$feuille->statut->couleur()">{{ $feuille->statut->libelle() }}</flux:badge>
                                        @if ($feuille->statut === App\Enums\StatutFeuille::Brouillon && $feuille->motif_renvoi)
                                            <flux:badge size="sm" color="amber" icon="arrow-uturn-left">À corriger</flux:badge>
                                            <flux:text class="mt-1 max-w-72 truncate text-xs" title="{{ $feuille->motif_renvoi }}">Retour : {{ $feuille->motif_renvoi }}</flux:text>
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
                <flux:pagination :paginator="$this->feuilles" class="app-card-footer" />
            @endif
        </div>
    </section>

    <flux:modal name="feuille-creation" class="w-full md:w-md">
        <form wire:submit="creer" class="space-y-5">
            <flux:heading size="lg">Nouvelle feuille de notes</flux:heading>
            <flux:select wire:model="type" label="Type d'évaluation" required>
                @foreach (App\Enums\TypeNote::cases() as $type)
                    <flux:select.option :value="$type->value">{{ $type->value }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="libelle" label="Libellé" placeholder="ex. DS 1" maxlength="100" required />
            @if ($sessionsControle !== [])
                <flux:select wire:model="session_controle_id" label="Session">
                    <flux:select.option value="">Session principale</flux:select.option>
                    @foreach ($sessionsControle as $id => $libelleSession)
                        <flux:select.option :value="$id">Contrôle : {{ $libelleSession }} (inscrits uniquement, type EXAMEN)</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="session_controle_id" />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="creer">Créer et saisir</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
