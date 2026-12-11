<?php

use App\Enums\StatutEvaluation;
use App\Exceptions\ConflitAcademiqueException;
use App\Models\ComposanteEvaluation;
use App\Models\ProgrammeMatiere;
use App\Services\RegleEvaluationService;
use App\Support\Centiemes;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Pondérations d'évaluation d'une matière de programme (D15). Ouvert par « ponderations-ouvrir » ;
 * émet « programme-modifie ». Toutes les règles (total 100 si vérifiée, structure modifiable, configuration
 * sans note, journal) sont celles de RegleEvaluationService::definir.
 */
new class extends Component {
    #[Locked]
    public ?int $programmeMatiereId = null;

    /** @var array<string, string> code de composante => poids saisi */
    public array $poids = [];

    public string $statut = '';

    #[On('ponderations-ouvrir')]
    public function ouvrir(int $programmeMatiereId): void
    {
        $configuration = ProgrammeMatiere::query()->with('unite.programme', 'regles.composante')->findOrFail($programmeMatiereId);
        Gate::authorize('modifier', $configuration->unite->programme);

        $this->resetValidation();
        $this->programmeMatiereId = $configuration->id;
        $this->statut = $configuration->evaluation_statut->value;
        $this->poids = $this->composantes->mapWithKeys(fn (ComposanteEvaluation $c): array => [$c->code => ''])->all();

        foreach ($configuration->regles as $regle) {
            $this->poids[$regle->composante->code] = rtrim(rtrim((string) $regle->poids, '0'), '.');
        }

        unset($this->configuration);
        Flux::modal('ponderations-modal')->show();
    }

    #[Computed]
    public function configuration(): ?ProgrammeMatiere
    {
        return $this->programmeMatiereId === null
            ? null
            : ProgrammeMatiere::query()->with(['matiere:id,intitule', 'unite:id,code,semestre'])->withCount('notes')->find($this->programmeMatiereId);
    }

    /**
     * @return Collection<int, ComposanteEvaluation>
     */
    #[Computed]
    public function composantes(): Collection
    {
        return ComposanteEvaluation::query()->where('actif', true)->orderBy('id')->get();
    }

    /**
     * Total saisi, en centièmes exacts (jamais de flottant) ; null si une valeur n'est pas un nombre valide.
     */
    #[Computed]
    public function total(): ?int
    {
        $total = 0;

        foreach ($this->poids as $valeur) {
            if (trim($valeur) === '') {
                continue;
            }

            $centiemes = Centiemes::depuis(str_replace(',', '.', trim($valeur)));

            if ($centiemes === null) {
                return null;
            }

            $total += $centiemes;
        }

        return $total;
    }

    public function enregistrer(): void
    {
        $configuration = ProgrammeMatiere::query()->with('unite.programme', 'matiere')->findOrFail($this->programmeMatiereId);
        Gate::authorize('modifier', $configuration->unite->programme);

        $this->validate(['statut' => ['required', Rule::enum(StatutEvaluation::class)]], [], ['statut' => 'statut']);

        $saisis = array_map(
            static fn (string $valeur): string => str_replace(',', '.', trim($valeur)),
            array_filter($this->poids, static fn (string $valeur): bool => trim($valeur) !== ''),
        );

        try {
            app(RegleEvaluationService::class)->definir($configuration, $saisis, StatutEvaluation::from($this->statut));
        } catch (ConflitAcademiqueException $e) {
            $this->addError('poids', $e->getMessage());

            return;
        }

        Flux::modal('ponderations-modal')->close();
        Flux::toast(variant: 'success', text: 'Pondérations enregistrées.');
        $this->dispatch('programme-modifie');
    }
}; ?>

<div>
    <flux:modal name="ponderations-modal" class="w-full md:w-lg">
        @if ($this->configuration)
            <form wire:submit="enregistrer" class="space-y-6">
                <div>
                    <flux:heading size="lg">Pondérations d'évaluation</flux:heading>
                    <flux:subheading>{{ $this->configuration->matiere->intitule }} · {{ $this->configuration->unite->code }} (S{{ $this->configuration->unite->semestre }})</flux:subheading>
                </div>

                @if ($this->configuration->notes_count > 0)
                    <flux:callout icon="lock-closed" variant="warning">
                        <flux:callout.text>
                            {{ $this->configuration->notes_count }} note(s) sont rattachées à cette matière : ses pondérations ne peuvent plus changer.
                        </flux:callout.text>
                    </flux:callout>
                @endif

                <div class="space-y-3">
                    @foreach ($this->composantes as $composante)
                        <flux:input
                            wire:key="poids-{{ $composante->code }}"
                            wire:model.live.debounce.400ms="poids.{{ $composante->code }}"
                            :label="$composante->libelle.' (%)'"
                            inputmode="decimal"
                            placeholder="Non évaluée"
                        />
                    @endforeach
                    <flux:error name="poids" />
                    <flux:error name="composante" />

                    @php($total = $this->total)
                    <div class="flex items-center justify-between text-sm" aria-live="polite">
                        <span>Total</span>
                        <span @class(['tabular font-semibold', 'text-success' => $total === 10000, 'text-warning' => $total !== 10000])>
                            {{ $total === null ? 'valeur invalide' : rtrim(rtrim(App\Support\Centiemes::formater($total, 2), '0'), '.').' %' }}
                        </span>
                    </div>
                </div>

                <flux:select wire:model="statut" label="Statut de la configuration" required>
                    <flux:select.option value="verifie">Vérifiée — utilisable pour le calcul (total 100 exigé)</flux:select.option>
                    <flux:select.option value="incomplet">Incomplète</flux:select.option>
                    <flux:select.option value="non_confirme">Non confirmée</flux:select.option>
                    <flux:select.option value="absent">Absente</flux:select.option>
                </flux:select>

                <flux:text class="text-sm">Seule une configuration vérifiée totalisant exactement 100 permet le calcul de la moyenne de la matière. L'enregistrement est journalisé sur le programme.</flux:text>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">Annuler</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
