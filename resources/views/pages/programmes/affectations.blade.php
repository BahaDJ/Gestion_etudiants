<?php

use App\Exceptions\ConflitAcademiqueException;
use App\Http\Requests\RemplacerAffectationRequest;
use App\Http\Requests\StoreAffectationRequest;
use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use App\Models\ProgrammeMatiere;
use App\Services\AffectationEnseignantService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Historique des enseignants d'une matière de programme, affectation d'un enseignant et remplacement.
 * Ouvert par l'événement « affectations-ouvrir » ; émet « affectation-modifiee ».
 */
new class extends Component {
    public ?int $programmeMatiereId = null;

    // Nouvelle affectation
    public string $enseignant_id = '';
    public string $date_debut = '';
    public string $date_fin = '';

    // Remplacement
    public ?int $remplacementId = null;
    public string $nouvel_enseignant_id = '';
    public string $date_effet = '';

    #[On('affectations-ouvrir')]
    public function ouvrir(int $programmeMatiereId): void
    {
        Gate::authorize('viewAny', AffectationEnseignant::class);
        ProgrammeMatiere::query()->findOrFail($programmeMatiereId);

        $this->resetValidation();
        $this->reset('enseignant_id', 'date_debut', 'date_fin', 'remplacementId', 'nouvel_enseignant_id', 'date_effet');
        $this->programmeMatiereId = $programmeMatiereId;
        $this->date_debut = now()->toDateString();

        Flux::modal('affectations-modal')->show();
    }

    #[Computed]
    public function configuration(): ?ProgrammeMatiere
    {
        return $this->programmeMatiereId === null
            ? null
            : ProgrammeMatiere::query()->with(['matiere:id,intitule', 'unite:id,code,semestre'])->find($this->programmeMatiereId);
    }

    #[Computed]
    public function historique(): Collection
    {
        $configuration = $this->configuration;

        return $configuration === null ? collect() : app(AffectationEnseignantService::class)->historique($configuration);
    }

    #[Computed]
    public function enseignants(): Collection
    {
        return Enseignant::query()->where('actif', true)->orderBy('nom')->orderBy('prenom')->get();
    }

    public function affecter(): void
    {
        Gate::authorize('create', AffectationEnseignant::class);

        $configuration = ProgrammeMatiere::query()->findOrFail($this->programmeMatiereId);
        $requete = ReglesFormulaire::pour(StoreAffectationRequest::class);

        $this->date_fin = trim($this->date_fin);

        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, ['enseignant_id', 'date_debut', 'date_fin']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        try {
            app(AffectationEnseignantService::class)->affecter(
                $configuration,
                Enseignant::query()->findOrFail((int) $donnees['enseignant_id']),
                $donnees['date_debut'],
                filled($donnees['date_fin'] ?? null) ? $donnees['date_fin'] : null,
            );
        } catch (ConflitAcademiqueException $e) {
            $this->addError('enseignant_id', $e->getMessage());

            return;
        }

        $this->reset('enseignant_id', 'date_fin');
        Flux::toast(variant: 'success', text: 'Enseignant affecté.');
        $this->dispatch('affectation-modifiee');
    }

    public function preparerRemplacement(int $affectationId): void
    {
        $affectation = AffectationEnseignant::query()->findOrFail($affectationId);
        Gate::authorize('replace', $affectation);

        $this->resetValidation();
        $this->remplacementId = $affectation->id;
        $this->nouvel_enseignant_id = '';
        $this->date_effet = now()->toDateString();
    }

    public function annulerRemplacement(): void
    {
        $this->reset('remplacementId', 'nouvel_enseignant_id', 'date_effet');
        $this->resetValidation();
    }

    public function remplacer(): void
    {
        $affectation = AffectationEnseignant::query()->findOrFail($this->remplacementId);
        Gate::authorize('replace', $affectation);

        $requete = ReglesFormulaire::pour(RemplacerAffectationRequest::class, ['affectation' => $affectation]);
        $regles = ReglesFormulaire::regles($requete, ['enseignant_id', 'date_effet']);
        $messages = [];

        // Les champs du formulaire de remplacement portent des noms distincts de ceux de l'affectation.
        foreach (ReglesFormulaire::messages($requete) as $cle => $message) {
            $messages[str_starts_with($cle, 'enseignant_id.') ? 'nouvel_'.$cle : $cle] = $message;
        }

        $this->validate(
            ['nouvel_enseignant_id' => $regles['enseignant_id'], 'date_effet' => $regles['date_effet']],
            $messages,
            ReglesFormulaire::attributs() + ['nouvel_enseignant_id' => 'nouvel enseignant'],
        );

        try {
            app(AffectationEnseignantService::class)->remplacer(
                $affectation,
                Enseignant::query()->findOrFail((int) $this->nouvel_enseignant_id),
                $this->date_effet,
            );
        } catch (ValidationException $e) {
            $erreurs = $e->errors();

            if (isset($erreurs['enseignant_id'])) {
                $erreurs['nouvel_enseignant_id'] = $erreurs['enseignant_id'];
                unset($erreurs['enseignant_id']);
            }

            throw ValidationException::withMessages($erreurs);
        } catch (ConflitAcademiqueException $e) {
            $this->addError('nouvel_enseignant_id', $e->getMessage());

            return;
        }

        $this->annulerRemplacement();
        Flux::toast(variant: 'success', text: 'Enseignant remplacé.');
        $this->dispatch('affectation-modifiee');
    }
}; ?>

<div>
    <flux:modal name="affectations-modal" class="w-full md:w-2xl">
        @if ($this->configuration)
            @php
                $aujourdhui = now()->toDateString();
            @endphp

            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Enseignants · {{ $this->configuration->matiere->intitule }}</flux:heading>
                    <flux:subheading>S{{ $this->configuration->unite->semestre }} · {{ $this->configuration->unite->code }}</flux:subheading>
                </div>

                <section>
                    <flux:heading>Historique des affectations</flux:heading>

                    @if ($this->historique->isEmpty())
                        <x-ui.empty-state icon="users" title="Aucune affectation" description="Aucun enseignant n'a encore été affecté à cette matière." class="!py-6" />
                    @else
                        <div class="mt-2 overflow-x-auto">
                            <flux:table>
                                <flux:table.columns>
                                    <flux:table.column>Enseignant</flux:table.column>
                                    <flux:table.column>Du</flux:table.column>
                                    <flux:table.column>Au</flux:table.column>
                                    <flux:table.column>État</flux:table.column>
                                    <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                                </flux:table.columns>
                                <flux:table.rows>
                                    @foreach ($this->historique as $affectation)
                                        @php
                                            $debut = $affectation->date_debut->toDateString();
                                            $fin = $affectation->date_fin?->toDateString();
                                            $enVigueur = $debut <= $aujourdhui && ($fin === null || $fin >= $aujourdhui);
                                        @endphp
                                        <flux:table.row :key="$affectation->id">
                                            <flux:table.cell variant="strong">{{ $affectation->enseignant->nom }} {{ $affectation->enseignant->prenom }}</flux:table.cell>
                                            <flux:table.cell class="tabular">{{ $affectation->date_debut->format('d/m/Y') }}</flux:table.cell>
                                            <flux:table.cell class="tabular">{{ $affectation->date_fin?->format('d/m/Y') ?? '—' }}</flux:table.cell>
                                            <flux:table.cell>
                                                @if ($enVigueur)
                                                    <flux:badge size="sm" color="green">En cours</flux:badge>
                                                @elseif ($debut > $aujourdhui)
                                                    <flux:badge size="sm" color="sky">À venir</flux:badge>
                                                @else
                                                    <flux:badge size="sm" color="zinc">Terminée</flux:badge>
                                                @endif
                                            </flux:table.cell>
                                            <flux:table.cell align="end">
                                                @if ($enVigueur)
                                                    <flux:button size="sm" variant="ghost" icon="arrows-right-left" wire:click="preparerRemplacement({{ $affectation->id }})">Remplacer</flux:button>
                                                @endif
                                            </flux:table.cell>
                                        </flux:table.row>
                                    @endforeach
                                </flux:table.rows>
                            </flux:table>
                        </div>
                    @endif
                </section>

                @if ($remplacementId !== null)
                    <form wire:submit="remplacer" class="space-y-4 app-panel">
                        <flux:heading>Remplacer l'enseignant</flux:heading>
                        <flux:text class="text-sm">L'affectation actuelle est clôturée la veille de la date d'effet ; le nouvel enseignant la poursuit.</flux:text>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:select wire:model="nouvel_enseignant_id" label="Nouvel enseignant" required>
                                <flux:select.option value="">Choisir un enseignant</flux:select.option>
                                @foreach ($this->enseignants as $enseignant)
                                    <flux:select.option :value="$enseignant->id" wire:key="remp-ens-{{ $enseignant->id }}">{{ $enseignant->nom }} {{ $enseignant->prenom }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input wire:model="date_effet" type="date" label="Date d'effet" required />
                        </div>

                        <div class="flex gap-2">
                            <flux:spacer />
                            <flux:button variant="ghost" wire:click="annulerRemplacement" type="button">Annuler</flux:button>
                            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="remplacer">Confirmer le remplacement</flux:button>
                        </div>
                    </form>
                @endif

                <form wire:submit="affecter" class="space-y-4 app-panel">
                    <flux:heading>Nouvelle affectation</flux:heading>

                    <flux:select wire:model="enseignant_id" label="Enseignant" required>
                        <flux:select.option value="">Choisir un enseignant</flux:select.option>
                        @foreach ($this->enseignants as $enseignant)
                            <flux:select.option :value="$enseignant->id" wire:key="aff-ens-{{ $enseignant->id }}">{{ $enseignant->nom }} {{ $enseignant->prenom }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="date_debut" type="date" label="Date de début" required />
                        <flux:input wire:model="date_fin" type="date" label="Date de fin" description="Laisser vide si l'affectation est en cours." />
                    </div>

                    <div class="flex gap-2">
                        <flux:spacer />
                        <flux:modal.close>
                            <flux:button variant="ghost" type="button">Fermer</flux:button>
                        </flux:modal.close>
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="affecter">Affecter</flux:button>
                    </div>
                </form>
            </div>
        @endif
    </flux:modal>
</div>
