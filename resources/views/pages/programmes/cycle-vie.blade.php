<?php

use App\Enums\StatutProgramme;
use App\Http\Requests\ChangerStatutProgrammeRequest;
use App\Http\Requests\DupliquerProgrammeRequest;
use App\Models\AnneeUniversitaire;
use App\Models\JournalAudit;
use App\Models\Programme;
use App\Services\JournalAuditService;
use App\Services\ProgrammeService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Cycle de vie d'un programme (D17), activation directe par un administrateur unique (provisoire),
 * duplication vers une année (D01) et journal. Toute écriture passe par ProgrammeService.
 */
new class extends Component {
    #[Locked]
    public int $programmeId;

    #[Locked]
    public ?string $cible = null;

    public string $motif = '';

    public string $annee_universitaire_id = '';

    public function mount(Programme $programme): void
    {
        Gate::authorize('view', $programme);

        $this->programmeId = $programme->id;
    }

    #[Computed]
    public function programme(): Programme
    {
        return Programme::query()->findOrFail($this->programmeId);
    }

    /**
     * @return Collection<int, JournalAudit>
     */
    #[Computed]
    public function journal(): Collection
    {
        return app(JournalAuditService::class)->pour($this->programme, 20);
    }

    // Une action d'un autre panneau (pondérations…) ajoute une entrée au journal.
    #[On('programme-modifie')]
    public function rafraichirJournal(): void
    {
        unset($this->journal);
    }

    /**
     * @return Collection<int, AnneeUniversitaire>
     */
    #[Computed]
    public function annees(): Collection
    {
        return AnneeUniversitaire::query()->where('actif', true)->orderByDesc('date_debut')->get(['id', 'libelle']);
    }

    public function activationDirectePossible(): bool
    {
        return Gate::allows('valider', $this->programme)
            && ! config('scolarite.programmes.revue_obligatoire')
            && in_array($this->programme->statut, [StatutProgramme::Brouillon, StatutProgramme::ACorriger], true);
    }

    public function demanderTransition(string $cible): void
    {
        Gate::authorize('changerStatut', [$this->programme, StatutProgramme::from($cible)]);

        $this->resetValidation();
        $this->cible = StatutProgramme::from($cible)->value;
        $this->motif = '';
        Flux::modal('programme-transition')->show();
    }

    public function appliquerTransition(): void
    {
        $this->cible === 'activation-directe'
            ? Gate::authorize('valider', $this->programme)
            : Gate::authorize('changerStatut', [$this->programme, StatutProgramme::from((string) $this->cible)]);

        $requete = ReglesFormulaire::pour(ChangerStatutProgrammeRequest::class, ['programme' => $this->programme]);
        $this->validate(['motif' => $requete->rules()['motif']], ReglesFormulaire::messages($requete), ReglesFormulaire::attributs());

        $service = app(ProgrammeService::class);
        $motif = $this->motif === '' ? null : $this->motif;

        if ($this->cible === 'activation-directe') {
            $service->valider($this->programme);
        } else {
            $service->changerStatut($this->programme, StatutProgramme::from((string) $this->cible), $motif);
        }

        Flux::modal('programme-transition')->close();
        Flux::toast(variant: 'success', text: 'Statut du programme mis à jour.');
        $this->apresModification();
    }

    public function demanderActivationDirecte(): void
    {
        Gate::authorize('valider', $this->programme);

        $this->resetValidation();
        $this->cible = 'activation-directe';
        $this->motif = '';
        Flux::modal('programme-transition')->show();
    }

    public function dupliquer(): void
    {
        Gate::authorize('dupliquer', $this->programme);

        $requete = ReglesFormulaire::pour(DupliquerProgrammeRequest::class, ['programme' => $this->programme]);
        /** @var array{annee_universitaire_id: int|string} $donnees */
        $donnees = $this->validate(ReglesFormulaire::regles($requete, ['annee_universitaire_id']), ReglesFormulaire::messages($requete), ReglesFormulaire::attributs());

        $copie = app(ProgrammeService::class)->dupliquer($this->programme, $donnees);

        Flux::modal('programme-duplication')->close();
        Flux::toast(variant: 'success', text: 'Programme dupliqué en brouillon.');
        $this->redirectRoute('programmes.show', $copie, navigate: true);
    }

    private function apresModification(): void
    {
        unset($this->programme, $this->journal);
        $this->dispatch('programme-modifie');
    }
}; ?>

@php
    $programme = $this->programme;
    $libelleCible = $cible === 'activation-directe' ? 'Validé' : ($cible ? StatutProgramme::from($cible)->libelle() : '');
@endphp

<section class="app-card mt-6">
    <div class="flex flex-wrap items-start justify-between gap-3 p-5 pb-3">
        <div>
            <flux:heading>Cycle de vie</flux:heading>
            <flux:text class="text-sm">
                Brouillon → En revue → Approuvé → Validé → Archivé. Seul un programme validé reçoit des classes et des notes ;
                la structure est figée pendant la revue, après approbation et après archivage.
            </flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach (array_values(array_filter($programme->statut->transitionsPossibles(), fn ($t) => Gate::allows('changerStatut', [$programme, $t]))) as $transition)
                <flux:button size="sm" :variant="$loop->first ? 'primary' : 'filled'" wire:click="demanderTransition('{{ $transition->value }}')">
                    {{ $transition->libelle() }}
                </flux:button>
            @endforeach
            @if ($this->activationDirectePossible())
                <flux:button size="sm" wire:click="demanderActivationDirecte">Valider directement</flux:button>
            @endif
            @can('dupliquer', $programme)
                <flux:modal.trigger name="programme-duplication">
                    <flux:button size="sm" icon="document-duplicate">Dupliquer vers une année</flux:button>
                </flux:modal.trigger>
            @endcan
        </div>
    </div>

    @if ($programme->programme_source_id)
        <flux:text class="px-5 pb-3 text-sm">
            Copie du <flux:link :href="route('programmes.show', $programme->programme_source_id)" wire:navigate>programme n° {{ $programme->programme_source_id }}</flux:link>.
        </flux:text>
    @endif

    @if ($this->journal->isEmpty())
        <flux:text class="px-5 pb-5 text-sm">Aucune action enregistrée pour ce programme.</flux:text>
    @else
        <ol class="space-y-2 border-t border-line px-5 py-4 text-sm">
            @foreach ($this->journal as $entree)
                <li wire:key="journal-{{ $entree->id }}" class="flex flex-wrap gap-x-2">
                    <span class="tabular text-zinc-500 dark:text-zinc-400">{{ $entree->created_at->format('d/m/Y H:i') }}</span>
                    <span class="font-medium">{{ $entree->user?->name ?? 'Système' }}</span>
                    <span>
                        @if ($entree->action === 'programme.statut')
                            {{ StatutProgramme::tryFrom($entree->details['de'] ?? '')?->libelle() }} → {{ StatutProgramme::tryFrom($entree->details['vers'] ?? '')?->libelle() }}
                        @elseif ($entree->action === 'programme.duplique')
                            créé par duplication ({{ $entree->details['annee'] ?? '' }})
                        @else
                            {{ match ($entree->action) {
                                'programme.cree' => 'brouillon créé',
                                'programme.modifie' => 'identité modifiée',
                                'programme.unite_ajoutee' => 'UE ajoutée : '.($entree->details['code'] ?? ''),
                                'programme.unite_modifiee' => 'UE modifiée : '.($entree->details['code'] ?? ''),
                                'programme.unite_supprimee' => 'UE supprimée : '.($entree->details['code'] ?? ''),
                                'programme.ecue_ajoutee' => 'matière ajoutée : '.($entree->details['matiere'] ?? '').' ('.($entree->details['unite'] ?? '').')',
                                'programme.ecue_modifiee' => 'matière modifiée',
                                'programme.ponderations_definies' => 'pondérations définies : '.($entree->details['matiere'] ?? '').' ('.collect($entree->details['poids'] ?? [])->map(fn ($p, $c) => $c.' '.$p)->implode(', ').')',
                                'programme.ecue_retiree' => 'matière retirée : '.($entree->details['matiere'] ?? '').' ('.($entree->details['unite'] ?? '').')',
                                'programme.correction_appliquee' => 'correction n° '.($entree->details['correction_id'] ?? '').' appliquée : '.($entree->details['cible'] ?? '').', '.($entree->details['champ'] ?? '').' '.($entree->details['avant'] ?? 'vide').' → '.($entree->details['apres'] ?? 'vide'),
                                default => $entree->action,
                            } }}
                        @endif
                    </span>
                    @if (filled($entree->details['motif'] ?? null))
                        <span class="text-zinc-500 dark:text-zinc-400">— {{ $entree->details['motif'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    <flux:modal name="programme-transition" class="w-full md:w-md">
        <form wire:submit="appliquerTransition" class="space-y-6">
            <div>
                <flux:heading size="lg">Passer à « {{ $libelleCible }} » ?</flux:heading>
                <flux:subheading>
                    @if ($cible === 'activation-directe')
                        Validation par un administrateur unique (workflow provisoire) : spécialité, année et au moins une UE sont exigées.
                    @elseif ($cible === 'a_corriger')
                        Le motif est obligatoire : il indique ce qui doit être corrigé.
                    @else
                        L'action sera enregistrée dans le journal du programme.
                    @endif
                </flux:subheading>
            </div>

            <flux:textarea wire:model="motif" label="Motif" rows="2" />
            <flux:error name="statut" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="appliquerTransition">Confirmer</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="programme-duplication" class="w-full md:w-md">
        <form wire:submit="dupliquer" class="space-y-6">
            <div>
                <flux:heading size="lg">Dupliquer le programme</flux:heading>
                <flux:subheading>Les UE, matières et règles d'évaluation sont copiées dans un nouveau brouillon. Ce programme-ci n'est pas modifié.</flux:subheading>
            </div>

            <flux:select wire:model="annee_universitaire_id" label="Année universitaire cible" required>
                <flux:select.option value="">Choisir une année</flux:select.option>
                @foreach ($this->annees as $annee)
                    <flux:select.option :value="$annee->id" wire:key="dup-annee-{{ $annee->id }}">{{ $annee->libelle }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="dupliquer">Dupliquer</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
