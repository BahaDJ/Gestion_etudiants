<?php

use App\Enums\StatutInscription;
use App\Http\Requests\CloturerInscriptionRequest;
use App\Http\Requests\StoreInscriptionRequest;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Services\InscriptionService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Historique d'inscription d'un étudiant (D08), intégré au profil. Toute écriture passe par InscriptionService.
 */
new class extends Component {
    #[Locked]
    public int $etudiantId;

    public string $classe_id = '';

    public string $annee_universitaire_id = '';

    public string $motif = '';

    #[Locked]
    public ?int $clotureId = null;

    public string $statut = 'terminee';

    public string $motifCloture = '';

    public function mount(Etudiant $etudiant): void
    {
        Gate::authorize('viewAny', [Inscription::class, $etudiant]);

        $this->etudiantId = $etudiant->id;
    }

    #[Computed]
    public function etudiant(): Etudiant
    {
        return Etudiant::query()->findOrFail($this->etudiantId);
    }

    /**
     * @return Collection<int, Inscription>
     */
    #[Computed]
    public function inscriptions(): Collection
    {
        return $this->etudiant->inscriptions()->with(['anneeUniversitaire', 'classe', 'programme'])->withCount('notes')->get();
    }

    /**
     * @return Collection<int, Classe>
     */
    #[Computed]
    public function classes(): Collection
    {
        return Classe::query()->actives()->orderBy('code')->get(['id', 'code', 'nom']);
    }

    /**
     * @return Collection<int, AnneeUniversitaire>
     */
    #[Computed]
    public function annees(): Collection
    {
        return AnneeUniversitaire::query()->where('actif', true)->orderByDesc('date_debut')->get(['id', 'libelle']);
    }

    public function ouvrirInscription(): void
    {
        Gate::authorize('create', [Inscription::class, $this->etudiant]);

        $this->resetValidation();
        $this->classe_id = (string) $this->etudiant->classe_id;
        $this->annee_universitaire_id = (string) ($this->annees->first()?->id ?? '');
        $this->motif = '';
        Flux::modal('inscription-form')->show();
    }

    public function inscrire(): void
    {
        Gate::authorize('create', [Inscription::class, $this->etudiant]);

        $requete = ReglesFormulaire::pour(StoreInscriptionRequest::class, ['etudiant' => $this->etudiant]);
        /** @var array{classe_id: int|string, annee_universitaire_id: int|string, motif?: ?string} $donnees */
        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, ['classe_id', 'annee_universitaire_id', 'motif']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        app(InscriptionService::class)->inscrire($this->etudiant, $donnees + ['motif' => null]);

        Flux::modal('inscription-form')->close();
        Flux::toast(variant: 'success', text: 'Inscription enregistrée.');
        $this->apresModification();
    }

    public function preparerCloture(int $id): void
    {
        $inscription = $this->inscriptionDeLEtudiant($id);
        Gate::authorize('cloturer', $inscription);

        $this->resetValidation();
        $this->clotureId = $inscription->id;
        $this->statut = StatutInscription::Terminee->value;
        $this->motifCloture = '';
        Flux::modal('inscription-cloture')->show();
    }

    public function cloturer(): void
    {
        $inscription = $this->inscriptionDeLEtudiant((int) $this->clotureId);
        Gate::authorize('cloturer', $inscription);

        $requete = ReglesFormulaire::pour(CloturerInscriptionRequest::class, ['inscription' => $inscription]);
        $this->validate(
            ['statut' => $requete->rules()['statut'], 'motifCloture' => $requete->rules()['motif']],
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs() + ['motifCloture' => 'motif'],
        );

        app(InscriptionService::class)->cloturer($inscription, StatutInscription::from($this->statut), $this->motifCloture === '' ? null : $this->motifCloture);

        Flux::modal('inscription-cloture')->close();
        Flux::toast(variant: 'success', text: 'Inscription clôturée.');
        $this->apresModification();
    }

    /** Empêche d'agir sur l'inscription d'un autre étudiant en manipulant l'identifiant. */
    private function inscriptionDeLEtudiant(int $id): Inscription
    {
        return Inscription::query()->where('etudiant_id', $this->etudiantId)->findOrFail($id);
    }

    private function apresModification(): void
    {
        unset($this->inscriptions, $this->etudiant);
        $this->dispatch('inscription-modifiee');
    }
}; ?>

<section class="app-card mt-6">
    <div class="flex flex-wrap items-start justify-between gap-3 p-5 pb-3">
        <div>
            <flux:heading>Inscriptions</flux:heading>
            <flux:text class="text-sm">Historique daté des classes et programmes suivis. Un changement de classe ferme l'inscription en cours et en ouvre une nouvelle.</flux:text>
        </div>
        @if ($this->inscriptions->doesntContain(fn ($inscription) => $inscription->statut === StatutInscription::Active))
            <flux:button size="sm" variant="primary" icon="plus" wire:click="ouvrirInscription">Inscrire</flux:button>
        @endif
    </div>

    @if ($this->inscriptions->isEmpty())
        <x-ui.empty-state icon="academic-cap" title="Aucune inscription" description="L'étudiant n'a pas encore d'inscription datée : seule sa classe courante est connue." />
    @else
        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Année</flux:table.column>
                    <flux:table.column>Classe</flux:table.column>
                    <flux:table.column class="hidden md:table-cell">Programme</flux:table.column>
                    <flux:table.column>Période</flux:table.column>
                    <flux:table.column>Statut</flux:table.column>
                    <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->inscriptions as $inscription)
                        <flux:table.row :key="'inscription-'.$inscription->id">
                            <flux:table.cell class="tabular">{{ $inscription->anneeUniversitaire->libelle }}</flux:table.cell>
                            <flux:table.cell variant="strong">{{ $inscription->classe->code }}</flux:table.cell>
                            <flux:table.cell class="hidden md:table-cell">
                                @if ($inscription->programme)
                                    <flux:link :href="route('programmes.show', $inscription->programme)" wire:navigate>{{ $inscription->programme->niveau->value }}</flux:link>
                                @else
                                    <span class="text-zinc-500 dark:text-zinc-400">—</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="tabular">
                                {{ $inscription->date_debut->format('d/m/Y') }} → {{ $inscription->date_fin?->format('d/m/Y') ?? 'en cours' }}
                                @if ($inscription->motif)
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $inscription->motif }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$inscription->statut === StatutInscription::Active ? 'green' : ($inscription->statut === StatutInscription::Annulee ? 'red' : 'zinc')">{{ $inscription->statut->libelle() }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                @if ($inscription->statut === StatutInscription::Active)
                                    <flux:button size="sm" variant="ghost" wire:click="preparerCloture({{ $inscription->id }})">Clôturer</flux:button>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    @endif

    <flux:modal name="inscription-form" class="w-full md:w-lg">
        <form wire:submit="inscrire" class="space-y-6">
            <div>
                <flux:heading size="lg">Nouvelle inscription</flux:heading>
                <flux:subheading>Le programme est celui de la classe choisie ; il doit appartenir à l'année choisie.</flux:subheading>
            </div>

            <flux:select wire:model="annee_universitaire_id" label="Année universitaire" required>
                <flux:select.option value="">Choisir une année</flux:select.option>
                @foreach ($this->annees as $annee)
                    <flux:select.option :value="$annee->id" wire:key="annee-{{ $annee->id }}">{{ $annee->libelle }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="classe_id" label="Classe" required>
                <flux:select.option value="">Choisir une classe</flux:select.option>
                @foreach ($this->classes as $classe)
                    <flux:select.option :value="$classe->id" wire:key="inscription-classe-{{ $classe->id }}">{{ $classe->code }} · {{ $classe->nom }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="motif" label="Motif (facultatif)" placeholder="Ex. redoublement, réorientation" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="inscrire">Inscrire</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="inscription-cloture" class="w-full md:w-md">
        <form wire:submit="cloturer" class="space-y-6">
            <div>
                <flux:heading size="lg">Clôturer l'inscription</flux:heading>
                <flux:subheading>La classe courante de l'étudiant ne change pas. Une inscription portant des notes ne peut pas être annulée.</flux:subheading>
            </div>

            <flux:radio.group wire:model="statut" label="Issue">
                <flux:radio value="terminee" label="Terminée (fin d'année)" />
                <flux:radio value="annulee" label="Annulée (inscription erronée)" />
            </flux:radio.group>

            <flux:input wire:model="motifCloture" label="Motif (facultatif)" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="cloturer">Clôturer</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
