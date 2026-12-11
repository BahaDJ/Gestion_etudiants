<?php

use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Espace enseignant (D09) : affectations de la fiche liée au compte connecté, en lecture seule.
 * Même règle que GET /api/mes-affectations : l'enseignant est déduit du compte, jamais d'un paramètre,
 * et aucune donnée d'étudiant n'est exposée.
 */
new #[Title('Mes affectations')] class extends Component {
    use WithPagination;

    #[Computed]
    public function enseignant(): ?Enseignant
    {
        $enseignant = auth()->user()?->enseignant;

        return $enseignant !== null && $enseignant->actif ? $enseignant : null;
    }

    #[Computed]
    public function affectations(): ?LengthAwarePaginator
    {
        if ($this->enseignant === null) {
            return null;
        }

        return AffectationEnseignant::query()->where('enseignant_id', $this->enseignant->id)
            ->with('programmeMatiere.matiere:id,intitule', 'programmeMatiere.unite.programme.specialite', 'programmeMatiere.unite.programme.anneeUniversitaire')
            ->orderByDesc('date_debut')->orderByDesc('id')
            ->paginate(15);
    }
}; ?>

<div>
    <x-ui.page-header title="Mes affectations" description="Les matières qui vous sont confiées, programme par programme." />

    @if ($this->enseignant === null)
        <flux:callout icon="information-circle" variant="secondary">
            <flux:callout.heading>Aucune fiche enseignant active</flux:callout.heading>
            <flux:callout.text>
                Votre compte n'est lié à aucune fiche enseignant active. Contactez un administrateur académique pour qu'il lie votre compte à votre fiche.
            </flux:callout.text>
        </flux:callout>
    @else
        <div class="app-card">
            <div class="app-toolbar">
                <flux:heading size="lg">{{ $this->enseignant->prenom }} {{ $this->enseignant->nom }}</flux:heading>
                <flux:text class="text-sm">Historique complet, du plus récent au plus ancien. Les affectations sont gérées par l'administration.</flux:text>
            </div>
            <div wire:loading.class="opacity-60" wire:target="gotoPage,nextPage,previousPage" class="transition-opacity">
                @if ($this->affectations->isEmpty())
                    <x-ui.empty-state icon="arrows-right-left" title="Aucune affectation" description="Aucune matière ne vous a encore été affectée." />
                @else
                    <div class="overflow-x-auto">
                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column>Matière</flux:table.column>
                                <flux:table.column class="hidden md:table-cell">Programme</flux:table.column>
                                <flux:table.column class="hidden lg:table-cell">Unité d'enseignement</flux:table.column>
                                <flux:table.column>Période</flux:table.column>
                                <flux:table.column class="hidden sm:table-cell">Année</flux:table.column>
                                <flux:table.column class="hidden sm:table-cell">État</flux:table.column>
                                <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @foreach ($this->affectations as $affectation)
                                    @php($unite = $affectation->programmeMatiere?->unite)
                                    <flux:table.row :key="$affectation->id">
                                        <flux:table.cell variant="strong">{{ $affectation->programmeMatiere?->matiere?->intitule ?? '—' }}</flux:table.cell>
                                        <flux:table.cell class="hidden md:table-cell">{{ $unite?->programme?->libelleCourt() ?? '—' }}</flux:table.cell>
                                        <flux:table.cell class="hidden lg:table-cell">{{ $unite ? $unite->code.' · S'.$unite->semestre : '—' }}</flux:table.cell>
                                        <flux:table.cell class="tabular">
                                            {{ $affectation->date_debut->format('d/m/Y') }} → {{ $affectation->date_fin?->format('d/m/Y') ?? 'sans date de fin' }}
                                        </flux:table.cell>
                                        <flux:table.cell class="hidden sm:table-cell">{{ $unite?->programme?->anneeUniversitaire?->libelle ?? '—' }}</flux:table.cell>
                                        <flux:table.cell class="hidden sm:table-cell">
                                            @php($etat = $affectation->etat())
                                            <flux:badge size="sm" :color="$etat->couleur()">{{ $etat->libelle() }}</flux:badge>
                                        </flux:table.cell>
                                        <flux:table.cell align="end">
                                            <div class="flex flex-wrap justify-end gap-1">
                                                @if ($etat === App\Enums\EtatAffectation::EnCours)
                                                    <flux:button size="xs" icon="pencil-square" :href="route('feuilles.index', ['matiere' => $affectation->programme_matiere_id])" wire:navigate>Feuilles de notes</flux:button>
                                                    <flux:button size="xs" variant="ghost" icon="users" :href="route('mes-etudiants', ['matiere' => $affectation->programme_matiere_id])" wire:navigate>Étudiants</flux:button>
                                                @elseif ($etat === App\Enums\EtatAffectation::Terminee)
                                                    {{-- Affectation terminée : feuilles consultables, plus aucune saisie (FeuilleNotesPolicy). --}}
                                                    <flux:button size="xs" variant="ghost" icon="clock" :href="route('feuilles.index', ['matiere' => $affectation->programme_matiere_id])" wire:navigate>Historique (lecture seule)</flux:button>
                                                @else
                                                    <flux:text class="text-xs">Débute le {{ $affectation->date_debut->format('d/m/Y') }}</flux:text>
                                                @endif
                                            </div>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    </div>

                    <flux:pagination :paginator="$this->affectations" class="app-card-footer" />
                @endif
            </div>
        </div>
    @endif
</div>
