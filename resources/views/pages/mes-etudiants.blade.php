<?php

use App\Models\Etudiant;
use App\Models\ProgrammeMatiere;
use App\Models\SaisieNote;
use App\Services\EspaceEnseignantService;
use App\Services\FeuilleNotesService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Espace enseignant — étudiants de l'effectif de mes matières EN COURS (même règle que les feuilles de notes), en
 * lecture seule. Aucune adresse e-mail ni donnée d'une autre matière : seulement nom, classe et les saisies de
 * l'étudiant sur MES feuilles. Toute fiche ouverte est revérifiée côté serveur (EspaceEnseignantService::peutVoir).
 */
new #[Title('Mes étudiants')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $recherche = '';

    #[Url(as: 'matiere')]
    public ?int $matiere = null;

    #[Locked]
    public ?int $etudiantId = null;

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'matiere'], true)) {
            $this->resetPage();
            $this->etudiantId = null;
        }
    }

    /**
     * @return Collection<int, ProgrammeMatiere>
     */
    #[Computed]
    public function matieres(): Collection
    {
        return ProgrammeMatiere::query()->whereIn('id', app(FeuilleNotesService::class)->matieresEnseignees(auth()->user()))
            ->with(['matiere:id,intitule', 'unite.programme.specialite'])->get()->toBase();
    }

    #[Computed]
    public function etudiants(): LengthAwarePaginator
    {
        return app(EspaceEnseignantService::class)->etudiants(auth()->user(), $this->matiere, $this->recherche)->paginate(20);
    }

    #[Computed]
    public function etudiant(): ?Etudiant
    {
        return $this->etudiantId === null ? null : Etudiant::query()->with('classe.programme')->find($this->etudiantId);
    }

    /**
     * @return Collection<int, SaisieNote>
     */
    #[Computed]
    public function saisies(): Collection
    {
        return $this->etudiant ? app(EspaceEnseignantService::class)->saisiesDe(auth()->user(), $this->etudiant) : collect();
    }

    public function ouvrir(int $id): void
    {
        $etudiant = Etudiant::query()->findOrFail($id);
        // Hors de mon effectif : même réponse qu'un identifiant inexistant.
        abort_unless(app(EspaceEnseignantService::class)->peutVoir(auth()->user(), $etudiant), 404);
        $this->etudiantId = $this->etudiantId === $etudiant->id ? null : $etudiant->id;
        unset($this->etudiant, $this->saisies);
    }
}; ?>

<div>
    <x-ui.page-header title="Mes étudiants" description="Les étudiants de vos matières en cours, et leurs saisies sur vos feuilles de notes." />

    @if ($this->matieres->isEmpty())
        <section class="app-card">
            <x-ui.empty-state icon="users" title="Aucune matière en cours" description="Aucune affectation en cours n'est liée à votre fiche enseignant : aucun étudiant à afficher." />
        </section>
    @else
        <div class="app-card app-toolbar mb-4 flex flex-wrap items-end gap-3">
            <flux:input wire:model.live.debounce.300ms="recherche" icon="magnifying-glass" placeholder="Nom ou prénom" aria-label="Rechercher un étudiant" class="max-w-sm" />
            <flux:select wire:model.live="matiere" aria-label="Filtrer par matière" class="max-w-md">
                <flux:select.option value="">Toutes mes matières en cours</flux:select.option>
                @foreach ($this->matieres as $pm)
                    <flux:select.option :value="$pm->id">{{ $pm->matiere->intitule }} · {{ $pm->unite->programme->libelleCourt() }} · S{{ $pm->unite->semestre }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <section class="app-card" aria-label="Étudiants">
            <div wire:loading.class="opacity-60" wire:target="recherche,matiere,gotoPage,nextPage,previousPage" class="transition-opacity">
                @if ($this->etudiants->isEmpty())
                    <x-ui.empty-state icon="users" title="Aucun étudiant" :description="trim($recherche) !== '' ? 'Aucun étudiant ne correspond à cette recherche.' : 'Aucun étudiant n\'est inscrit dans les classes de ces matières.'" />
                @else
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Étudiant</flux:table.column>
                            <flux:table.column>Classe</flux:table.column>
                            <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->etudiants as $e)
                                <flux:table.row :key="'e'.$e->id">
                                    <flux:table.cell variant="strong">{{ $e->nom }} {{ $e->prenom }}</flux:table.cell>
                                    <flux:table.cell>{{ $e->classe->code }}</flux:table.cell>
                                    <flux:table.cell align="end">
                                        <flux:button size="sm" variant="ghost" icon="eye" wire:click="ouvrir({{ $e->id }})" :aria-expanded="$etudiantId === $e->id ? 'true' : 'false'">Saisies</flux:button>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                    <flux:pagination :paginator="$this->etudiants" class="app-card-footer" />
                @endif
            </div>
        </section>

        @if ($this->etudiant)
            <section class="app-card mt-6 p-4" aria-labelledby="detail-titre">
                <flux:heading id="detail-titre" size="lg" level="2">{{ $this->etudiant->prenom }} {{ $this->etudiant->nom }} · {{ $this->etudiant->classe->code }}</flux:heading>
                <flux:text class="text-sm">Saisies sur vos feuilles uniquement. Les moyennes et résultats officiels relèvent de l'administration académique.</flux:text>
                @if ($this->saisies->isEmpty())
                    <x-ui.empty-state icon="clipboard-document-list" title="Aucune saisie" description="Aucune note n'a encore été saisie pour cet étudiant sur vos feuilles." />
                @else
                    <flux:table class="mt-3">
                        <flux:table.columns>
                            <flux:table.column>Matière</flux:table.column>
                            <flux:table.column>Évaluation</flux:table.column>
                            <flux:table.column align="end">Saisie</flux:table.column>
                            <flux:table.column>Feuille</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->saisies as $s)
                                <flux:table.row :key="'s'.$s->id">
                                    <flux:table.cell>{{ $s->feuille->programmeMatiere->matiere->intitule }}</flux:table.cell>
                                    <flux:table.cell>
                                        <flux:link :href="route('feuilles.show', $s->feuille_notes_id)" wire:navigate>{{ $s->feuille->libelle }}</flux:link>
                                        @if ($s->feuille->session_controle_id !== null)
                                            <flux:badge size="sm" color="violet">Contrôle</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell align="end" class="tabular">{{ $s->statut === App\Enums\StatutSaisie::Note ? str_replace('.', ',', (string) $s->valeur) : $s->statut->libelle() }}</flux:table.cell>
                                    <flux:table.cell><flux:badge size="sm" :color="$s->feuille->statut->couleur()">{{ $s->feuille->statut->libelle() }}</flux:badge></flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
            </section>
        @endif
    @endif
</div>
