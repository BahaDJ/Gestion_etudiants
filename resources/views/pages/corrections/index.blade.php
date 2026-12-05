<?php

use App\Enums\StatutCorrection;
use App\Http\Requests\ProposerCorrectionRequest;
use App\Models\CorrectionDonnees;
use App\Models\Programme;
use App\Services\CorrectionDonneesService;
use App\Services\DetectionAnomaliesService;
use App\Support\AnomalieDetectee;
use App\Support\ChampsCorrigeables;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Anomalies des données sources et corrections (D12). Les anomalies sont recalculées à chaque affichage par
 * DetectionAnomaliesService, limitées aux programmes visibles par le compte ; toute proposition passe par
 * CorrectionDonneesService après une étape de confirmation.
 */
new #[Title('Anomalies et corrections')] class extends Component {
    use WithPagination;

    #[Url(as: 'onglet')]
    public string $onglet = 'anomalies';

    #[Url(as: 'programme')]
    public string $filtreProgramme = '';

    #[Url(as: 'gravite')]
    public string $filtreGravite = '';

    #[Url(as: 'etat')]
    public string $filtreEtat = 'a_traiter';

    #[Url(as: 'statut')]
    public string $filtreStatut = 'ouvertes';

    #[Url(as: 'q')]
    public string $search = '';

    #[Locked]
    public ?string $cleAnomalie = null;

    public string $champ = '';

    public string $valeur_proposee = '';

    public string $motif = '';

    public string $reference_source = '';

    public bool $confirmation = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', CorrectionDonnees::class);
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['filtreProgramme', 'filtreStatut', 'onglet'], true)) {
            $this->resetPage();
        }
    }

    public function updatedChamp(): void
    {
        $this->valeur_proposee = $this->valeurActuelle() ?? '';
        $this->confirmation = false;
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset('filtreProgramme', 'filtreGravite', 'filtreEtat', 'filtreStatut', 'search');
        $this->resetPage();
    }

    /**
     * @return list<AnomalieDetectee>
     */
    #[Computed]
    public function anomalies(): array
    {
        return app(DetectionAnomaliesService::class)->pourLecteur(Auth::user());
    }

    /**
     * @return list<AnomalieDetectee>
     */
    #[Computed]
    public function anomaliesFiltrees(): array
    {
        $recherche = mb_strtolower(trim($this->search));

        return array_values(array_filter($this->anomalies, fn (AnomalieDetectee $a): bool => ($this->filtreProgramme === '' || (string) $a->programme->id === $this->filtreProgramme)
            && ($this->filtreGravite === '' || $a->code->gravite() === $this->filtreGravite)
            && match ($this->filtreEtat) {
                'a_traiter' => in_array($a->etat, ['ouverte', 'en_cours', 'decision'], true),
                'toutes' => true,
                default => $a->etat === $this->filtreEtat,
            }
            && ($recherche === '' || str_contains(mb_strtolower($a->libelleCible().' '.$a->code->value.' '.$a->code->libelle()), $recherche))));
    }

    /**
     * @return Collection<int, Programme>
     */
    #[Computed]
    public function programmes(): Collection
    {
        return Programme::query()->visiblesPar(Auth::user())->with(['specialite', 'anneeUniversitaire'])->orderBy('niveau')->orderBy('id')->get();
    }

    /**
     * @return LengthAwarePaginator<int, CorrectionDonnees>
     */
    #[Computed]
    public function corrections(): LengthAwarePaginator
    {
        return CorrectionDonnees::query()
            ->with(['programme.specialite', 'programme.anneeUniversitaire', 'proposant:id,name'])
            ->whereIn('programme_id', $this->programmes->modelKeys())
            ->when($this->filtreProgramme !== '', fn ($q) => $q->where('programme_id', (int) $this->filtreProgramme))
            ->when($this->filtreStatut === 'ouvertes', fn ($q) => $q->whereIn('statut', StatutCorrection::OUVERTS))
            ->when(StatutCorrection::tryFrom($this->filtreStatut) !== null, fn ($q) => $q->where('statut', $this->filtreStatut))
            ->orderByDesc('id')
            ->paginate(15);
    }

    /**
     * @return array{a_traiter: int, elevee: int, decisions: int, en_attente: int}
     */
    #[Computed]
    public function compteurs(): array
    {
        $aTraiter = array_filter($this->anomalies, fn (AnomalieDetectee $a): bool => in_array($a->etat, ['ouverte', 'en_cours', 'decision'], true));

        return [
            'a_traiter' => count($aTraiter),
            'elevee' => count(array_filter($aTraiter, fn (AnomalieDetectee $a): bool => $a->code->gravite() === 'elevee')),
            'decisions' => count(array_filter($aTraiter, fn (AnomalieDetectee $a): bool => $a->etat === 'decision')),
            'en_attente' => CorrectionDonnees::query()->whereIn('programme_id', $this->programmes->modelKeys())->whereIn('statut', StatutCorrection::OUVERTS)->count(),
        ];
    }

    /** Anomalie en cours de proposition, retrouvée dans la liste visible (aucun identifiant forgé ne passe). */
    #[Computed]
    public function anomalie(): ?AnomalieDetectee
    {
        foreach ($this->anomalies as $anomalie) {
            if ($anomalie->cle() === $this->cleAnomalie) {
                return $anomalie;
            }
        }

        return null;
    }

    public function peutProposer(AnomalieDetectee $anomalie): bool
    {
        return $anomalie->champsProposables() !== []
            && $anomalie->programme->statut->editableEnBrouillon()
            && Gate::allows('create', [CorrectionDonnees::class, $anomalie->programme]);
    }

    public function valeurActuelle(): ?string
    {
        $anomalie = $this->anomalie;

        return $anomalie === null || $this->champ === '' ? null : ChampsCorrigeables::valeur($anomalie->cible, $this->champ);
    }

    public function valeurImportee(): ?string
    {
        return $this->anomalie?->cible->valeurs_importees[$this->champ] ?? null;
    }

    public function ouvrirProposition(string $cle): void
    {
        $this->cleAnomalie = $cle;
        unset($this->anomalie);
        $anomalie = $this->anomalie ?? abort(404);
        Gate::authorize('create', [CorrectionDonnees::class, $anomalie->programme]);

        $this->resetValidation();
        $this->reset('motif', 'reference_source', 'confirmation');
        $this->champ = $anomalie->champsProposables()[0] ?? '';
        $this->valeur_proposee = $this->valeurActuelle() ?? '';
        Flux::modal('correction-proposition')->show();
    }

    /** Première étape : contrôle du formulaire, puis récapitulatif à confirmer. */
    public function verifierProposition(): void
    {
        $anomalie = $this->anomalie ?? abort(404);
        Gate::authorize('create', [CorrectionDonnees::class, $anomalie->programme]);

        $requete = ReglesFormulaire::pour(ProposerCorrectionRequest::class, ['programme' => $anomalie->programme]);
        $this->validate(
            ReglesFormulaire::regles($requete, ['champ', 'valeur_proposee', 'motif', 'reference_source']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs() + ['valeur_proposee' => 'valeur proposée', 'reference_source' => 'référence de la source', 'champ' => 'champ'],
        );

        if (! in_array($this->champ, $anomalie->champsProposables(), true)) {
            $this->addError('champ', 'Ce champ n\'est pas concerné par l\'anomalie ou a déjà une correction en cours.');

            return;
        }

        $this->confirmation = true;
    }

    public function proposer(): void
    {
        $anomalie = $this->anomalie ?? abort(404);
        Gate::authorize('create', [CorrectionDonnees::class, $anomalie->programme]);

        try {
            $correction = app(CorrectionDonneesService::class)->proposer($anomalie->programme, [
                'cible_type' => $anomalie->cibleType,
                'cible_id' => $anomalie->cible->getKey(),
                'champ' => $this->champ,
                'valeur_proposee' => $this->valeur_proposee,
                'motif' => $this->motif,
                'reference_source' => $this->reference_source,
                'anomalie' => $anomalie->code->value,
            ]);
        } catch (ValidationException $e) {
            $this->confirmation = false;

            if (isset($e->errors()['statut'])) {
                Flux::toast(variant: 'danger', heading: 'Proposition refusée', text: $e->errors()['statut'][0]);

                return;
            }

            throw $e;
        }

        Flux::modal('correction-proposition')->close();
        Flux::toast(variant: 'success', text: 'Correction proposée. Soumettez-la à la revue depuis sa fiche.');
        $this->redirectRoute('corrections.show', $correction, navigate: true);
    }
}; ?>

@php
    $affiche = fn (?string $v) => $v ?? 'vide';
    $couleurEtat = fn (string $etat) => match ($etat) {
        'ouverte' => 'amber', 'en_cours' => 'blue', 'resolue' => 'green', 'decision' => 'purple', default => 'zinc',
    };
    $origines = ['import' => 'Fiche (import)', 'detection' => 'Constat en base', 'import_et_detection' => 'Fiche et constat'];
@endphp

<div>
    <x-ui.page-header
        title="Anomalies et corrections"
        description="Écarts relevés dans les fiches officielles ou constatés en base, et corrections proposées, revues puis appliquées (D12). Les valeurs importées d'origine sont toujours conservées."
        :breadcrumbs="[['label' => 'Anomalies et corrections']]"
    />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card label="Anomalies à traiter" :value="$this->compteurs['a_traiter']" icon="exclamation-triangle" />
        <x-ui.stat-card label="Gravité élevée" :value="$this->compteurs['elevee']" icon="shield-exclamation" hint="Une valeur académique est incertaine" />
        <x-ui.stat-card label="Décisions institutionnelles" :value="$this->compteurs['decisions']" icon="scale" hint="Aucune correction de valeur possible ici" />
        <x-ui.stat-card label="Corrections en cours" :value="$this->compteurs['en_attente']" icon="clipboard-document-check" hint="Proposées, en revue ou approuvées" />
    </div>

    <div class="mt-6 flex gap-2" role="tablist">
        <flux:button size="sm" :variant="$onglet === 'anomalies' ? 'primary' : 'ghost'" wire:click="$set('onglet', 'anomalies')" role="tab" :aria-selected="$onglet === 'anomalies' ? 'true' : 'false'">Anomalies</flux:button>
        <flux:button size="sm" :variant="$onglet === 'corrections' ? 'primary' : 'ghost'" wire:click="$set('onglet', 'corrections')" role="tab" :aria-selected="$onglet === 'corrections' ? 'true' : 'false'">Corrections</flux:button>
    </div>

    <div class="app-card mt-3">
        <div class="grid gap-3 app-toolbar sm:grid-cols-2 lg:grid-cols-[1fr_16rem_12rem_12rem_auto]">
            @if ($onglet === 'anomalies')
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher (UE, ECUE, code)" clearable aria-label="Rechercher une anomalie" />
            @else
                <div></div>
            @endif

            <flux:select wire:model.live="filtreProgramme" aria-label="Filtrer par programme">
                <flux:select.option value="">Tous les programmes</flux:select.option>
                @foreach ($this->programmes as $programme)
                    <flux:select.option :value="$programme->id" wire:key="filtre-prog-{{ $programme->id }}">{{ $programme->libelleCourt() }} ({{ $programme->statut->libelle() }})</flux:select.option>
                @endforeach
            </flux:select>

            @if ($onglet === 'anomalies')
                <flux:select wire:model.live="filtreGravite" aria-label="Filtrer par gravité">
                    <flux:select.option value="">Toutes gravités</flux:select.option>
                    <flux:select.option value="elevee">Élevée</flux:select.option>
                    <flux:select.option value="faible">Faible</flux:select.option>
                </flux:select>

                <flux:select wire:model.live="filtreEtat" aria-label="Filtrer par état">
                    <flux:select.option value="a_traiter">À traiter</flux:select.option>
                    <flux:select.option value="ouverte">Sans correction</flux:select.option>
                    <flux:select.option value="en_cours">Correction en cours</flux:select.option>
                    <flux:select.option value="decision">Décision requise</flux:select.option>
                    <flux:select.option value="resolue">Résolues</flux:select.option>
                    <flux:select.option value="information">Informations</flux:select.option>
                    <flux:select.option value="toutes">Toutes</flux:select.option>
                </flux:select>
            @else
                <flux:select wire:model.live="filtreStatut" aria-label="Filtrer par statut">
                    <flux:select.option value="ouvertes">En cours</flux:select.option>
                    @foreach (StatutCorrection::cases() as $statut)
                        <flux:select.option :value="$statut->value">{{ $statut->libelle() }}</flux:select.option>
                    @endforeach
                    <flux:select.option value="toutes">Toutes</flux:select.option>
                </flux:select>
                <div></div>
            @endif

            <flux:button variant="ghost" icon="x-mark" wire:click="reinitialiserFiltres">Réinitialiser</flux:button>
        </div>

        <div wire:loading.class="opacity-60" class="transition-opacity">
            @if ($onglet === 'anomalies')
                @if ($this->anomaliesFiltrees === [])
                    <x-ui.empty-state icon="check-circle" title="Aucune anomalie" description="Aucune anomalie ne correspond à ces critères dans les programmes que vous pouvez consulter." />
                @else
                    <div class="overflow-x-auto">
                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column>Élément</flux:table.column>
                                <flux:table.column>Anomalie</flux:table.column>
                                <flux:table.column class="hidden lg:table-cell">Constat</flux:table.column>
                                <flux:table.column>Gravité</flux:table.column>
                                <flux:table.column>État</flux:table.column>
                                <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @foreach ($this->anomaliesFiltrees as $anomalie)
                                    <flux:table.row :key="$anomalie->cle()">
                                        <flux:table.cell>
                                            <div class="font-medium text-zinc-900 dark:text-white">{{ $anomalie->libelleCible() }}</div>
                                            <flux:link class="text-xs" :href="route('programmes.show', $anomalie->programme)" wire:navigate>{{ $anomalie->programme->libelleCourt() }}</flux:link>
                                        </flux:table.cell>
                                        <flux:table.cell class="max-w-md whitespace-normal">
                                            <div>{{ $anomalie->code->libelle() }}</div>
                                            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                                <code>{{ $anomalie->code->value }}</code> · {{ $origines[$anomalie->origine] }}
                                                @if ($anomalie->code->champs() !== [])
                                                    · {{ implode(', ', array_map(fn ($c) => ChampsCorrigeables::libelle($c), $anomalie->code->champs())) }}
                                                @endif
                                            </div>
                                            <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $anomalie->code->actionRecommandee() }}</div>
                                        </flux:table.cell>
                                        <flux:table.cell class="hidden max-w-sm whitespace-normal text-xs lg:table-cell">{{ implode(' ', $anomalie->preuves) }}</flux:table.cell>
                                        <flux:table.cell>
                                            <flux:badge size="sm" :color="$anomalie->code->gravite() === 'elevee' ? 'red' : 'zinc'">{{ $anomalie->code->gravite() === 'elevee' ? 'Élevée' : 'Faible' }}</flux:badge>
                                        </flux:table.cell>
                                        <flux:table.cell>
                                            <flux:badge size="sm" :color="$couleurEtat($anomalie->etat)">{{ $anomalie->libelleEtat() }}</flux:badge>
                                            @foreach ($anomalie->correctionsOuvertes as $champ => $id)
                                                <flux:link class="block text-xs" :href="route('corrections.show', $id)" wire:navigate>Correction n° {{ $id }}</flux:link>
                                            @endforeach
                                        </flux:table.cell>
                                        <flux:table.cell align="end">
                                            @if ($anomalie->etat !== 'resolue' && $this->peutProposer($anomalie))
                                                <flux:button size="sm" icon="pencil-square" wire:click="ouvrirProposition('{{ $anomalie->cle() }}')">Proposer</flux:button>
                                            @endif
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    </div>
                @endif
            @else
                @if ($this->corrections->isEmpty())
                    <x-ui.empty-state icon="clipboard-document-check" title="Aucune correction" description="Aucune correction ne correspond à ces critères." />
                @else
                    <div class="overflow-x-auto">
                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column>N°</flux:table.column>
                                <flux:table.column>Élément et champ</flux:table.column>
                                <flux:table.column>Valeurs</flux:table.column>
                                <flux:table.column class="hidden md:table-cell">Proposée par</flux:table.column>
                                <flux:table.column>Statut</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @foreach ($this->corrections as $correction)
                                    <flux:table.row :key="$correction->id">
                                        <flux:table.cell class="tabular">
                                            <flux:link :href="route('corrections.show', $correction)" wire:navigate>{{ $correction->id }}</flux:link>
                                        </flux:table.cell>
                                        <flux:table.cell class="whitespace-normal">
                                            <div class="font-medium text-zinc-900 dark:text-white">{{ $correction->cible_libelle }}</div>
                                            <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ ChampsCorrigeables::libelle($correction->champ) }} · {{ $correction->programme->libelleCourt() }}</div>
                                        </flux:table.cell>
                                        <flux:table.cell class="tabular">{{ $affiche($correction->valeur_initiale) }} → {{ $affiche($correction->valeur_proposee) }}</flux:table.cell>
                                        <flux:table.cell class="hidden md:table-cell">{{ $correction->proposant?->name ?? '—' }}</flux:table.cell>
                                        <flux:table.cell><flux:badge size="sm" :color="$correction->statut->couleur()">{{ $correction->statut->libelle() }}</flux:badge></flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    </div>

                    <flux:pagination :paginator="$this->corrections" class="app-card-footer" />
                @endif
            @endif
        </div>
    </div>

    <flux:modal name="correction-proposition" class="w-full md:w-xl">
        @if ($this->anomalie)
            @php($anomalie = $this->anomalie)
            <form wire:submit="{{ $confirmation ? 'proposer' : 'verifierProposition' }}" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ $confirmation ? 'Confirmer la proposition' : 'Proposer une correction' }}</flux:heading>
                    <flux:subheading>{{ $anomalie->libelleCible() }} — {{ $anomalie->code->libelle() }}</flux:subheading>
                </div>

                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-lg border border-line p-3 text-sm">
                    <dt class="text-zinc-500 dark:text-zinc-400">Source</dt>
                    <dd>{{ $anomalie->cible->source_document ?? 'Saisie manuelle' }}{{ $anomalie->cible->source_section ? ' — '.$anomalie->cible->source_section : '' }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">Constat</dt>
                    <dd>{{ implode(' ', $anomalie->preuves) }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">Valeur actuelle</dt>
                    <dd class="tabular">{{ $affiche($this->valeurActuelle()) }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">Valeur importée</dt>
                    <dd class="tabular">{{ is_array($anomalie->cible->valeurs_importees) ? $affiche($this->valeurImportee()) : 'non conservée' }}</dd>
                </dl>

                @if ($confirmation)
                    <flux:callout icon="information-circle" variant="secondary">
                        <flux:callout.text>
                            {{ ucfirst(ChampsCorrigeables::libelle($champ)) }} : <strong>{{ $affiche($this->valeurActuelle()) }}</strong> → <strong>{{ $affiche($valeur_proposee === '' ? null : $valeur_proposee) }}</strong>.
                            La proposition ne modifie rien : elle doit être soumise, approuvée puis appliquée.
                        </flux:callout.text>
                    </flux:callout>
                    <flux:text class="text-sm"><strong>Motif :</strong> {{ $motif }}</flux:text>
                @else
                    <flux:select wire:model.live="champ" label="Champ">
                        @foreach ($anomalie->champsProposables() as $c)
                            <flux:select.option :value="$c">{{ ucfirst(ChampsCorrigeables::libelle($c)) }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if ($champ === 'regime')
                        <flux:select wire:model="valeur_proposee" label="Valeur proposée">
                            <flux:select.option value="">Aucun (vide)</flux:select.option>
                            <flux:select.option value="mixte">Mixte</flux:select.option>
                            <flux:select.option value="controle_continu">Contrôle continu</flux:select.option>
                        </flux:select>
                    @else
                        <flux:input wire:model="valeur_proposee" label="Valeur proposée" description="Laissez la valeur actuelle pour la confirmer telle quelle ; videz le champ pour confirmer une absence." maxlength="255" autocomplete="off" />
                    @endif

                    <flux:textarea wire:model="motif" label="Motif" rows="2" required />
                    <flux:input wire:model="reference_source" label="Référence de la source" placeholder="Ex. fiche UE, §6.2, page 3" maxlength="255" />
                @endif
                <flux:error name="champ" />

                <div class="flex gap-2">
                    @if ($confirmation)
                        <flux:button variant="ghost" wire:click="$set('confirmation', false)">Modifier</flux:button>
                    @endif
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost">Annuler</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled">{{ $confirmation ? 'Confirmer la proposition' : 'Vérifier' }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
