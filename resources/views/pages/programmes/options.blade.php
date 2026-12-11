<?php

use App\Enums\StatutChoixOption;
use App\Models\ChoixOption;
use App\Models\GroupeOption;
use App\Models\Programme;
use App\Models\UniteEnseignement;
use App\Services\OptionService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * UE optionnelles d'un programme (D-OPT) : groupes (UE, nombre de choix, période), ouverture et fermeture,
 * validation / rejet / annulation motivés des choix des étudiants, étudiants au choix incomplet. Aucun choix
 * automatique. Écritures : OptionService ; droits : ChoixOptionPolicy.
 */
new #[Title('UE optionnelles')] class extends Component {
    #[Locked]
    public Programme $programme;

    public string $semestre = '';

    public string $libelle = '';

    public string $nombre_choix = '1';

    /** @var list<string> */
    public array $unites = [];

    public string $choix_debut = '';

    public string $choix_fin = '';

    /** [choix, action] pour une décision motivée (rejet, annulation). */
    #[Locked]
    public ?array $decision = null;

    public string $motif_decision = '';

    public function mount(Programme $programme): void
    {
        Gate::authorize('voirProgramme', [ChoixOption::class, $programme]);
        $this->programme = $programme;
    }

    /**
     * @return Collection<int, GroupeOption>
     */
    #[Computed]
    public function groupes(): Collection
    {
        return GroupeOption::query()->with(['unites:id,code,intitule', 'choix' => fn ($q) => $q->with(['etudiant:id,nom,prenom', 'unite:id,code'])->orderBy('id')])
            ->where('programme_id', $this->programme->id)->orderBy('semestre')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, UniteEnseignement>
     */
    #[Computed]
    public function optionnelles(): Collection
    {
        return UniteEnseignement::query()->where('programme_id', $this->programme->id)->where('optionnelle', true)
            ->whereDoesntHave('groupesOptions')->orderBy('semestre')->orderBy('code')->get();
    }

    public function creer(): void
    {
        Gate::authorize('configurer', ChoixOption::class);
        app(OptionService::class)->creerGroupe($this->programme, (int) $this->semestre, $this->libelle, (int) $this->nombre_choix, array_map('intval', $this->unites), $this->choix_debut ?: null, $this->choix_fin ?: null);
        $this->reset('semestre', 'libelle', 'nombre_choix', 'unites', 'choix_debut', 'choix_fin');
        unset($this->groupes, $this->optionnelles);
        Flux::modal('groupe')->close();
        Flux::toast(variant: 'success', text: 'Groupe d\'options créé.');
    }

    public function statut(int $groupeId, string $statut): void
    {
        Gate::authorize('configurer', ChoixOption::class);
        app(OptionService::class)->changerStatut($this->groupes->firstWhere('id', $groupeId) ?? abort(404), $statut);
        unset($this->groupes);
    }

    public function valider(int $choixId): void
    {
        $choix = $this->choix($choixId);
        Gate::authorize('decider', $choix);
        app(OptionService::class)->decider($choix, true);
        unset($this->groupes);
        Flux::toast(variant: 'success', text: 'Choix validé.');
    }

    public function ouvrirDecision(int $choixId, string $action): void
    {
        $this->decision = ['choix' => $choixId, 'action' => $action === 'annuler' ? 'annuler' : 'rejeter'];
        $this->motif_decision = '';
        Flux::modal('decision')->show();
    }

    public function decider(): void
    {
        $this->resetErrorBag();
        $choix = $this->choix((int) ($this->decision['choix'] ?? 0));
        Gate::authorize('decider', $choix);
        $service = app(OptionService::class);
        $this->decision['action'] === 'annuler' ? $service->annuler($choix, $this->motif_decision) : $service->decider($choix, false, $this->motif_decision);
        $this->decision = null;
        unset($this->groupes);
        Flux::modal('decision')->close();
        Flux::toast(variant: 'success', text: 'Décision enregistrée.');
    }

    private function choix(int $id): ChoixOption
    {
        return ChoixOption::query()->whereHas('groupe', fn ($q) => $q->where('programme_id', $this->programme->id))->findOrFail($id);
    }
}; ?>

<div>
    <x-ui.page-header title="Options · {{ $programme->libelleCourt() }}" description="Groupes d'UE optionnelles, choix des étudiants et validation administrative. Un semestre comportant un groupe reste non calculable tant que les choix validés ne sont pas complets." :breadcrumbs="[['label' => 'Programmes', 'href' => route('programmes.index')], ['label' => $programme->libelleCourt(), 'href' => route('programmes.show', $programme)], ['label' => 'Options']]">
        @can('configurer', App\Models\ChoixOption::class)
            <x-slot:actions>
                <flux:modal.trigger name="groupe"><flux:button variant="primary" icon="plus" :disabled="$this->optionnelles->isEmpty()">Nouveau groupe</flux:button></flux:modal.trigger>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    @if ($this->optionnelles->isNotEmpty())
        <flux:callout icon="exclamation-triangle" variant="warning" class="mb-6">
            <flux:callout.text>UE optionnelles hors de tout groupe (non calculables, D-OPT-01) : {{ $this->optionnelles->map(fn ($u) => $u->code.' (S'.$u->semestre.')')->join(', ') }}.</flux:callout.text>
        </flux:callout>
    @endif

    @forelse ($this->groupes as $groupe)
        @php $incomplets = app(App\Services\OptionService::class)->incomplets($groupe); @endphp
        <section class="app-card mb-6 p-4" wire:key="g{{ $groupe->id }}" aria-labelledby="g{{ $groupe->id }}-titre">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading id="g{{ $groupe->id }}-titre" size="lg" level="2">S{{ $groupe->semestre }} · {{ $groupe->libelle }}</flux:heading>
                <flux:badge size="sm" :color="['brouillon' => 'zinc', 'ouvert' => 'green', 'ferme' => 'sky'][$groupe->statut] ?? 'zinc'">{{ ucfirst($groupe->statut) }}</flux:badge>
                <flux:text class="text-sm">{{ $groupe->nombre_choix }} choix parmi {{ $groupe->unites->pluck('code')->join(', ') }}
                    @if ($groupe->choix_fin) · jusqu'au {{ $groupe->choix_fin->format('d/m/Y H:i') }} @endif</flux:text>
                @can('configurer', App\Models\ChoixOption::class)
                    <div class="ms-auto">
                        @if ($groupe->statut !== 'ouvert')
                            <flux:button size="sm" wire:click="statut({{ $groupe->id }}, 'ouvert')">Ouvrir les choix</flux:button>
                        @else
                            <flux:button size="sm" wire:click="statut({{ $groupe->id }}, 'ferme')">Fermer les choix</flux:button>
                        @endif
                    </div>
                @endcan
            </div>

            @if ($incomplets->isNotEmpty())
                <flux:text class="mt-2 text-sm text-amber-700 dark:text-amber-400">Choix incomplets ({{ $incomplets->count() }}) : {{ $incomplets->map(fn ($l) => $l['etudiant']->nom.' '.$l['etudiant']->prenom.' ('.$l['valides'].'/'.$groupe->nombre_choix.')')->join(', ') }}</flux:text>
            @endif

            @if ($groupe->choix->isNotEmpty())
                <flux:table class="mt-3">
                    <flux:table.columns>
                        <flux:table.column>Étudiant</flux:table.column>
                        <flux:table.column>UE</flux:table.column>
                        <flux:table.column>Statut</flux:table.column>
                        <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($groupe->choix as $choix)
                            <flux:table.row :key="'c'.$choix->id">
                                <flux:table.cell>{{ $choix->etudiant->nom }} {{ $choix->etudiant->prenom }}</flux:table.cell>
                                <flux:table.cell>{{ $choix->unite->code }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" :color="$choix->statut->couleur()">{{ $choix->statut->libelle() }}</flux:badge>
                                    @if ($choix->motif_decision)<flux:text class="text-xs">{{ $choix->motif_decision }}</flux:text>@endif
                                </flux:table.cell>
                                <flux:table.cell align="end">
                                    @can('decider', $choix)
                                        @if ($choix->statut === App\Enums\StatutChoixOption::Soumis)
                                            <flux:button size="xs" variant="ghost" icon="check" wire:click="valider({{ $choix->id }})">Valider</flux:button>
                                            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="ouvrirDecision({{ $choix->id }}, 'rejeter')">Rejeter</flux:button>
                                        @else
                                            <flux:button size="xs" variant="ghost" wire:click="ouvrirDecision({{ $choix->id }}, 'annuler')">Annuler</flux:button>
                                        @endif
                                    @endcan
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </section>
    @empty
        <section class="app-card"><x-ui.empty-state icon="squares-plus" title="Aucun groupe d'options" description="Créez un groupe à partir des UE optionnelles du programme." /></section>
    @endforelse

    @can('configurer', App\Models\ChoixOption::class)
    <flux:modal name="groupe" class="w-full max-w-lg">
        <form wire:submit="creer" class="space-y-4">
            <flux:heading size="lg">Nouveau groupe d'options</flux:heading>
            <flux:select wire:model="semestre" label="Semestre" required>
                <flux:select.option value="">—</flux:select.option>
                @foreach ($programme->niveau->semestres() as $n)
                    <flux:select.option :value="$n">S{{ $n }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="libelle" label="Libellé" required maxlength="150" />
            <flux:checkbox.group wire:model="unites" label="UE optionnelles du groupe">
                @foreach ($this->optionnelles as $u)
                    <flux:checkbox :value="$u->id" :label="'S'.$u->semestre.' · '.$u->code.' — '.$u->intitule" />
                @endforeach
            </flux:checkbox.group>
            <flux:error name="unites" />
            <flux:input type="number" min="1" wire:model="nombre_choix" label="Nombre de choix exigés" required />
            <flux:error name="nombre_choix" />
            <div class="grid grid-cols-2 gap-3">
                <flux:input type="datetime-local" wire:model="choix_debut" label="Ouverture" />
                <flux:input type="datetime-local" wire:model="choix_fin" label="Clôture" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Créer</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan

    @if (auth()->user()?->aPermission(App\Enums\Permission::InscriptionsGerer))
    <flux:modal name="decision" class="w-full max-w-lg">
        <form wire:submit="decider" class="space-y-4">
            <flux:heading size="lg">{{ ($decision['action'] ?? '') === 'annuler' ? 'Annuler un choix validé' : 'Rejeter le choix' }}</flux:heading>
            <flux:textarea wire:model="motif_decision" label="Motif (communiqué et journalisé)" required rows="3" />
            <flux:error name="motif_decision" />
            <flux:error name="choix" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Fermer</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Confirmer</flux:button>
            </div>
        </form>
    </flux:modal>
    @endif
</div>
