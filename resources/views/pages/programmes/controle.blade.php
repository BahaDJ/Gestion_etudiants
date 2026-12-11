<?php

use App\Models\Etudiant;
use App\Models\InscriptionControle;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\SessionControle;
use App\Services\EligibiliteControleService;
use App\Services\SessionControleService;
use Flux\Flux;
use App\Services\EtudiantService;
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
 * Sessions de contrôle d'un programme : création (version de règles en vigueur), cycle, éligibilité par étudiant
 * (EligibiliteControleService, à partir des résultats officiels figés), inscriptions et annulations administratives
 * motivées. Les notes de contrôle se saisissent sur des feuilles dédiées (page Feuilles de notes).
 */
new #[Title('Sessions de contrôle')] class extends Component {
    use WithPagination;

    public const PAR_PAGE = 25;

    #[Url(as: 'q')]
    public string $recherche = '';

    /** Filtre d'éligibilité de la page affichée : '' (tous) ou un statut. */
    public string $filtre = '';

    #[Locked]
    public Programme $programme;

    #[Locked]
    public ?int $sessionId = null;

    public string $semestre = '';

    public string $libelle = '';

    public string $inscriptions_debut = '';

    public string $inscriptions_fin = '';

    public string $examens_debut = '';

    public string $examens_fin = '';

    /** Inscription ou annulation administrative en cours : [etudiant, pm] ou [inscription]. */
    #[Locked]
    public ?array $action = null;

    public string $motif = '';

    public function mount(Programme $programme): void
    {
        Gate::authorize('voirProgramme', [SessionControle::class, $programme]);
        $this->programme = $programme->load('anneeUniversitaire');
        $this->sessionId = $this->sessions->first()?->id;
    }

    /**
     * @return Collection<int, SessionControle>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return SessionControle::query()->with('regleAcademique')->where('programme_id', $this->programme->id)->orderBy('semestre')->get();
    }

    #[Computed]
    public function session(): ?SessionControle
    {
        return $this->sessions->firstWhere('id', $this->sessionId);
    }

    public function updatedRecherche(): void
    {
        $this->resetPage();
    }

    /**
     * Cohorte paginée : l'éligibilité n'est évaluée que pour la page affichée.
     *
     * @return LengthAwarePaginator<int, Etudiant>
     */
    #[Computed]
    public function etudiants(): LengthAwarePaginator
    {
        return Etudiant::query()->whereHas('classe', fn ($q) => $q->where('programme_id', $this->programme->id))
            ->when(trim($this->recherche) !== '', fn (Builder $q) => app(EtudiantService::class)->appliquerRecherche($q, $this->recherche))
            ->orderBy('nom')->orderBy('prenom')->orderBy('id')->paginate(self::PAR_PAGE);
    }

    /**
     * @return list<array{etudiant: Etudiant, eligibilite: array<string, mixed>, inscriptions: Collection<int, InscriptionControle>}>
     */
    #[Computed]
    public function lignes(): array
    {
        if ($this->session === null) {
            return [];
        }

        $ids = array_map(fn (Etudiant $e) => $e->id, $this->etudiants->items());
        $inscriptions = InscriptionControle::query()->where('session_controle_id', $this->session->id)->where('statut', InscriptionControle::INSCRITE)
            ->whereIn('etudiant_id', $ids)->get()->groupBy('etudiant_id');
        $lignes = [];

        foreach ($this->etudiants->items() as $e) {
            $eligibilite = app(EligibiliteControleService::class)->evaluer($this->session, $e);

            if ($this->filtre === '' || $eligibilite['statut'] === $this->filtre) {
                $lignes[] = ['etudiant' => $e, 'eligibilite' => $eligibilite, 'inscriptions' => $inscriptions->get($e->id, collect())];
            }
        }

        return $lignes;
    }

    /**
     * Inscriptions actives d'étudiants qui ne suivent plus ce programme (changement de classe ou transfert) : visibles
     * pour être annulées explicitement, jamais annulées automatiquement.
     *
     * @return Collection<int, InscriptionControle>
     */
    #[Computed]
    public function orphelines(): Collection
    {
        if ($this->session === null) {
            return collect();
        }

        return InscriptionControle::query()->with(['etudiant:id,nom,prenom', 'programmeMatiere:id,code_ecue'])
            ->where('session_controle_id', $this->session->id)->where('statut', InscriptionControle::INSCRITE)
            ->whereDoesntHave('etudiant.classe', fn ($q) => $q->where('programme_id', $this->programme->id))->get();
    }

    public function choisir(int $id): void
    {
        $this->sessionId = $this->sessions->firstWhere('id', $id)?->id;
        unset($this->session, $this->lignes, $this->orphelines);
    }

    public function creer(): void
    {
        Gate::authorize('create', SessionControle::class);
        $session = app(SessionControleService::class)->creer($this->programme, (int) $this->semestre, $this->libelle, $this->inscriptions_debut, $this->inscriptions_fin, $this->examens_debut ?: null, $this->examens_fin ?: null);
        $this->reset('semestre', 'libelle', 'inscriptions_debut', 'inscriptions_fin', 'examens_debut', 'examens_fin');
        unset($this->sessions);
        $this->choisir($session->id);
        Flux::modal('session')->close();
        Flux::toast(variant: 'success', text: 'Session de contrôle créée.');
    }

    public function avancer(): void
    {
        $session = $this->session ?? abort(404);
        Gate::authorize('update', $session);
        app(SessionControleService::class)->avancer($session);
        unset($this->sessions, $this->session, $this->lignes);
        Flux::toast(variant: 'success', text: 'Étape suivante : '.$this->session?->statut->libelle().'.');
    }

    public function ouvrirInscription(int $etudiantId, int $pmId): void
    {
        $this->action = ['etudiant' => $etudiantId, 'pm' => $pmId];
        $this->motif = '';
        Flux::modal('motif')->show();
    }

    public function ouvrirAnnulation(int $inscriptionId): void
    {
        $this->action = ['inscription' => $inscriptionId];
        $this->motif = '';
        Flux::modal('motif')->show();
    }

    public function confirmer(): void
    {
        $this->resetErrorBag();
        $session = $this->session ?? abort(404);
        $service = app(SessionControleService::class);

        if (isset($this->action['inscription'])) {
            $inscription = InscriptionControle::query()->where('session_controle_id', $session->id)->findOrFail($this->action['inscription']);
            Gate::authorize('inscrireAdministrativement', $session);
            $service->annuler($inscription, true, $this->motif);
            $texte = 'Inscription annulée.';
        } else {
            Gate::authorize('inscrireAdministrativement', $session);
            $etudiant = Etudiant::query()->whereHas('classe', fn ($q) => $q->where('programme_id', $this->programme->id))->findOrFail($this->action['etudiant'] ?? 0);
            $pm = ProgrammeMatiere::query()->whereHas('unite', fn ($q) => $q->where('programme_id', $this->programme->id))->findOrFail($this->action['pm'] ?? 0);
            $service->inscrire($session, $etudiant, $pm, true, $this->motif);
            $texte = 'Inscription enregistrée.';
        }

        $this->action = null;
        unset($this->lignes, $this->orphelines);
        Flux::modal('motif')->close();
        Flux::toast(variant: 'success', text: $texte);
    }
}; ?>

<div>
    <x-ui.page-header title="Contrôle · {{ $programme->libelleCourt() }}" description="Sessions de rattrapage : éligibilité établie à partir des résultats officiels figés et des règles approuvées ; jamais d'inscription sans éligibilité." :breadcrumbs="[['label' => 'Programmes', 'href' => route('programmes.index')], ['label' => $programme->libelleCourt(), 'href' => route('programmes.show', $programme)], ['label' => 'Contrôle']]">
        @can('create', App\Models\SessionControle::class)
            <x-slot:actions>
                <flux:modal.trigger name="session"><flux:button variant="primary" icon="plus">Nouvelle session</flux:button></flux:modal.trigger>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    @if ($this->sessions->isEmpty())
        <section class="app-card"><x-ui.empty-state icon="calendar" title="Aucune session de contrôle" description="Une session exige une version de règles approuvée pour l'année du programme." /></section>
    @else
        <div class="app-card app-toolbar mb-6 flex flex-wrap items-center gap-2" role="group" aria-label="Sessions">
            @foreach ($this->sessions as $s)
                <flux:button size="sm" :variant="$s->id === $sessionId ? 'primary' : 'ghost'" wire:click="choisir({{ $s->id }})" wire:key="s{{ $s->id }}">
                    S{{ $s->semestre }} · {{ $s->libelle }}
                </flux:button>
            @endforeach
        </div>

        @if ($this->session)
            @php $session = $this->session; @endphp
            <section class="app-card mb-6 flex flex-wrap items-center gap-3 p-4" aria-label="Session sélectionnée">
                <flux:badge :color="$session->statut->couleur()">{{ $session->statut->libelle() }}</flux:badge>
                <flux:text class="text-sm">Inscriptions du {{ $session->inscriptions_debut->format('d/m/Y') }} au {{ $session->inscriptions_fin->format('d/m/Y') }}
                    @if ($session->examens_debut) · examens du {{ $session->examens_debut->format('d/m/Y') }} au {{ $session->examens_fin?->format('d/m/Y') }} @endif
                    · règles v{{ $session->regleAcademique->version }}</flux:text>
                @can('update', $session)
                    @if ($session->statut->suivant())
                        <flux:button size="sm" icon="arrow-right" class="ms-auto" wire:click="avancer" wire:confirm="Passer la session à l'étape « {{ $session->statut->suivant()->libelle() }} » ?">Passer à : {{ $session->statut->suivant()->libelle() }}</flux:button>
                    @endif
                @endcan
            </section>

            @if ($this->orphelines->isNotEmpty())
                <flux:callout icon="exclamation-triangle" variant="warning" class="mb-6">
                    <flux:callout.heading>Inscriptions d'étudiants sortis du programme</flux:callout.heading>
                    <flux:callout.text>
                        Ces étudiants ne suivent plus ce programme : ils ne figurent plus sur les feuilles de contrôle. Leur inscription n'est jamais annulée automatiquement.
                    </flux:callout.text>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($this->orphelines as $o)
                            <li class="flex flex-wrap items-center gap-2" wire:key="o{{ $o->id }}">
                                {{ $o->etudiant->nom }} {{ $o->etudiant->prenom }} · {{ $o->programmeMatiere->code_ecue }}
                                @can('inscrireAdministrativement', $session)
                                    <flux:button size="xs" variant="ghost" wire:click="ouvrirAnnulation({{ $o->id }})">Annuler</flux:button>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                </flux:callout>
            @endif

            <div class="app-card app-toolbar mb-4 flex flex-wrap items-end gap-3">
                <flux:input wire:model.live.debounce.400ms="recherche" icon="magnifying-glass" placeholder="Rechercher un étudiant" aria-label="Rechercher un étudiant" class="max-w-sm" />
                <flux:select wire:model.live="filtre" aria-label="Filtrer par éligibilité" class="max-w-56">
                    <flux:select.option value="">Toutes les éligibilités</flux:select.option>
                    <flux:select.option value="eligible">Éligibles</flux:select.option>
                    <flux:select.option value="indetermine">Indéterminées</flux:select.option>
                    <flux:select.option value="non_eligible">Non éligibles</flux:select.option>
                </flux:select>
                <flux:text class="text-xs">Le filtre s'applique à la page affichée.</flux:text>
            </div>

            <section class="app-card" aria-label="Éligibilité et inscriptions">
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Étudiant</flux:table.column>
                            <flux:table.column>Éligibilité</flux:table.column>
                            <flux:table.column>Éléments</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->lignes as $ligne)
                                @php
                                    $el = $ligne['eligibilite'];
                                    $couleur = ['eligible' => 'green', 'non_eligible' => 'zinc', 'indetermine' => 'amber'][$el['statut']] ?? 'zinc';
                                @endphp
                                <flux:table.row :key="'e'.$ligne['etudiant']->id">
                                    <flux:table.cell variant="strong">{{ $ligne['etudiant']->nom }} {{ $ligne['etudiant']->prenom }}</flux:table.cell>
                                    <flux:table.cell>
                                        <flux:badge size="sm" :color="$couleur">{{ ['eligible' => 'Éligible', 'non_eligible' => 'Non éligible', 'indetermine' => 'Indéterminée'][$el['statut']] ?? $el['statut'] }}</flux:badge>
                                        <flux:text class="text-xs">{{ $el['raison'] }}</flux:text>
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        <ul class="space-y-1">
                                            @foreach ($el['matieres'] as $m)
                                                @php $inscrite = $ligne['inscriptions']->firstWhere('programme_matiere_id', $m['programme_matiere_id']); @endphp
                                                <li class="flex flex-wrap items-center gap-2 text-sm" wire:key="m{{ $ligne['etudiant']->id }}-{{ $m['programme_matiere_id'] }}">
                                                    <span class="font-medium">{{ $m['code'] }}</span>
                                                    <flux:text class="text-xs">{{ $m['raison'] }}</flux:text>
                                                    @if ($inscrite)
                                                        <flux:badge size="sm" color="sky">Inscrit(e)</flux:badge>
                                                        @can('inscrireAdministrativement', $session)
                                                            <flux:button size="xs" variant="ghost" wire:click="ouvrirAnnulation({{ $inscrite->id }})">Annuler</flux:button>
                                                        @endcan
                                                    @elseif ($m['statut'] === 'eligible')
                                                        @can('inscrireAdministrativement', $session)
                                                            <flux:button size="xs" variant="ghost" icon="plus" wire:click="ouvrirInscription({{ $ligne['etudiant']->id }}, {{ $m['programme_matiere_id'] }})">Inscrire</flux:button>
                                                        @endcan
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
                @if ($this->lignes === [])
                    <x-ui.empty-state icon="users" title="Aucun étudiant à afficher" description="Aucun étudiant de cette page ne correspond à la recherche ou au filtre." />
                @endif
                <flux:pagination :paginator="$this->etudiants" class="app-card-footer" />
            </section>
        @endif
    @endif

    @can('create', App\Models\SessionControle::class)
    <flux:modal name="session" class="w-full max-w-lg">
        <form wire:submit="creer" class="space-y-4">
            <flux:heading size="lg">Nouvelle session de contrôle</flux:heading>
            <flux:select wire:model="semestre" label="Semestre" required>
                <flux:select.option value="">—</flux:select.option>
                @foreach ($programme->niveau->semestres() as $n)
                    <flux:select.option :value="$n">S{{ $n }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="semestre" />
            <flux:input wire:model="libelle" label="Libellé" required maxlength="150" />
            <div class="grid grid-cols-2 gap-3">
                <flux:input type="date" wire:model="inscriptions_debut" label="Début des inscriptions" required />
                <flux:input type="date" wire:model="inscriptions_fin" label="Fin des inscriptions" required />
                <flux:input type="date" wire:model="examens_debut" label="Début des examens" />
                <flux:input type="date" wire:model="examens_fin" label="Fin des examens" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Créer</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan

    @if ($this->session && auth()->user()?->can('inscrireAdministrativement', $this->session))
    <flux:modal name="motif" class="w-full max-w-lg">
        <form wire:submit="confirmer" class="space-y-4">
            <flux:heading size="lg">{{ isset($action['inscription']) ? 'Annuler l\'inscription' : 'Inscription administrative' }}</flux:heading>
            <flux:textarea wire:model="motif" label="Motif (journalisé)" required rows="3" />
            <flux:error name="programme_matiere_id" />
            <flux:error name="session" />
            <flux:error name="inscription" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Fermer</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Confirmer</flux:button>
            </div>
        </form>
    </flux:modal>
    @endif
</div>
