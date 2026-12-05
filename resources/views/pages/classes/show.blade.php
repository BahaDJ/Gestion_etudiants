<?php

use App\Enums\Permission;
use App\Http\Requests\StoreInscriptionRequest;
use App\Http\Requests\UpdateClasseRequest;
use App\Models\AnneeUniversitaire;
use App\Models\Classe;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\Programme;
use App\Services\ClasseService;
use App\Services\InscriptionService;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Détail de la classe')] class extends Component {
    use WithPagination;

    #[Locked]
    public int $classeId;

    public string $code = '';
    public string $nom = '';
    public string $programme_id = '';

    public string $rechercheEtudiant = '';
    public string $etudiant_id = '';
    public string $annee_universitaire_id = '';
    public string $motif = '';

    public function mount(Classe $classe): void
    {
        Gate::authorize('view', $classe);

        $this->classeId = $classe->id;
    }

    #[Computed]
    public function classe(): Classe
    {
        return app(ClasseService::class)->charger(Classe::query()->findOrFail($this->classeId));
    }

    /**
     * Étudiants dont c'est la classe courante, avec leur inscription active (D08).
     */
    #[Computed]
    public function etudiants(): LengthAwarePaginator
    {
        // Noms et e-mails : réservés aux comptes qui lisent les dossiers étudiants.
        Gate::authorize('viewAny', Etudiant::class);

        return Etudiant::query()->where('classe_id', $this->classeId)
            ->with('inscriptionActive.anneeUniversitaire')
            ->orderBy('nom')->orderBy('prenom')->orderBy('id')
            ->paginate(20);
    }

    /**
     * @return Collection<int, Programme>
     */
    #[Computed]
    public function programmesValides(): Collection
    {
        return Programme::query()->valides()->with('specialite', 'anneeUniversitaire')->orderBy('niveau')->get();
    }

    /**
     * @return Collection<int, AnneeUniversitaire>
     */
    #[Computed]
    public function annees(): Collection
    {
        return AnneeUniversitaire::query()->where('actif', true)->orderByDesc('date_debut')->get(['id', 'libelle']);
    }

    /**
     * Étudiants sans inscription active (un étudiant déjà inscrit change de classe depuis sa fiche).
     *
     * @return Collection<int, Etudiant>
     */
    #[Computed]
    public function candidats(): Collection
    {
        $motif = '%'.addcslashes(trim($this->rechercheEtudiant), '%_\\').'%';

        return Etudiant::query()->doesntHave('inscriptionActive')
            ->when(trim($this->rechercheEtudiant) !== '', fn ($q) => $q->where(fn ($g) => $g
                ->where('nom', 'ilike', $motif)->orWhere('prenom', 'ilike', $motif)->orWhere('email', 'ilike', $motif)
                ->orWhereRaw("(prenom || ' ' || nom) ilike ?", [$motif])))
            ->orderBy('nom')->orderBy('prenom')->limit(20)->get(['id', 'nom', 'prenom', 'email']);
    }

    public function ouvrirEdition(): void
    {
        Gate::authorize('update', $this->classe);

        $this->resetValidation();
        $this->code = $this->classe->code;
        $this->nom = $this->classe->nom;
        $this->programme_id = (string) ($this->classe->programme_id ?? '');
        Flux::modal('classe-edition')->show();
    }

    public function modifier(): void
    {
        $classe = Classe::query()->findOrFail($this->classeId);
        Gate::authorize('update', $classe);

        $this->code = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->code) ?? '');
        $this->nom = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->nom) ?? '');
        $requete = ReglesFormulaire::pour(UpdateClasseRequest::class, ['classe' => $classe], 'PUT');
        /** @var array{code: string, nom: string, programme_id?: string|null} $donnees */
        $donnees = $this->validate(
            ReglesFormulaire::regles($requete, ['code', 'nom', 'programme_id']),
            ReglesFormulaire::messages($requete),
            ReglesFormulaire::attributs(),
        );

        app(ClasseService::class)->modifier($classe, $donnees);

        unset($this->classe);
        Flux::modal('classe-edition')->close();
        Flux::toast(variant: 'success', text: 'Classe modifiée.');
    }

    public function demanderChangementStatut(): void
    {
        Gate::authorize('changerStatut', $this->classe);

        Flux::modal('classe-statut')->show();
    }

    public function changerStatut(): void
    {
        $classe = Classe::query()->findOrFail($this->classeId);
        Gate::authorize('changerStatut', $classe);
        Flux::modal('classe-statut')->close();

        try {
            app(ClasseService::class)->changerStatut($classe, ! $classe->actif);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', heading: 'Archivage impossible', text: (string) collect($e->errors())->flatten()->first());

            return;
        }

        unset($this->classe);
        Flux::toast(variant: 'success', text: $classe->actif ? 'Classe archivée.' : 'Classe réactivée.');
    }

    public function ouvrirInscription(): void
    {
        Gate::authorize(Permission::InscriptionsGerer->value);

        $this->resetValidation();
        $this->reset('rechercheEtudiant', 'etudiant_id', 'motif');
        $annee = $this->classe->programme?->annee_universitaire_id;
        $this->annee_universitaire_id = (string) ($annee ?? $this->annees->first()?->id ?? '');
        Flux::modal('classe-inscription')->show();
    }

    public function inscrire(): void
    {
        $this->validate(['etudiant_id' => ['required', 'integer']], ['etudiant_id.required' => 'Choisissez un étudiant.'], ['etudiant_id' => 'étudiant']);

        $etudiant = Etudiant::query()->findOrFail((int) $this->etudiant_id);
        Gate::authorize('create', [Inscription::class, $etudiant]);

        $requete = ReglesFormulaire::pour(StoreInscriptionRequest::class, ['etudiant' => $etudiant]);
        $regles = ReglesFormulaire::regles($requete, ['annee_universitaire_id', 'motif']);
        /** @var array{annee_universitaire_id: string, motif?: ?string} $donnees */
        $donnees = $this->validate($regles, ReglesFormulaire::messages($requete), ReglesFormulaire::attributs());

        // Même chemin que l'inscription depuis la fiche étudiant : verrous, contrôles D08 et journal.
        app(InscriptionService::class)->inscrire($etudiant, [
            'classe_id' => $this->classeId,
            'annee_universitaire_id' => $donnees['annee_universitaire_id'],
            'motif' => ($donnees['motif'] ?? '') === '' ? null : $donnees['motif'],
        ]);

        unset($this->classe, $this->candidats);
        Flux::modal('classe-inscription')->close();
        Flux::toast(variant: 'success', text: "{$etudiant->prenom} {$etudiant->nom} est inscrit(e) dans la classe.");
    }
}; ?>

<div>
    @php($classe = $this->classe)

    <x-ui.page-header
        :title="$classe->code.' — '.$classe->nom"
        description="Contexte académique, effectifs et étudiants de la classe."
        :breadcrumbs="[['label' => 'Classes', 'href' => route('classes.index')], ['label' => $classe->code]]"
    >
        <x-slot:actions>
            @can('update', $classe)
                <flux:button icon="pencil-square" wire:click="ouvrirEdition">Modifier</flux:button>
            @endcan
            @can('changerStatut', $classe)
                <flux:button :icon="$classe->actif ? 'archive-box' : 'arrow-uturn-left'" wire:click="demanderChangementStatut">
                    {{ $classe->actif ? 'Archiver' : 'Réactiver' }}
                </flux:button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 mb-6 sm:grid-cols-3">
        <x-ui.stat-card label="Étudiants (classe courante)" :value="$classe->etudiants_count" icon="users" />
        <x-ui.stat-card label="Inscriptions actives" :value="$classe->inscriptions_actives_count" icon="identification" />
        <div class="p-5 app-card">
            <flux:text class="text-sm">Statut</flux:text>
            <div class="mt-2">
                @if ($classe->actif)
                    <flux:badge color="green">Active</flux:badge>
                @else
                    <flux:badge color="zinc">Archivée</flux:badge>
                    <flux:text class="mt-2 text-sm">Aucune nouvelle inscription n'est acceptée.</flux:text>
                @endif
            </div>
        </div>
    </div>

    <div class="mb-6 app-card">
        <div class="p-4 space-y-3">
            <flux:heading size="lg">Contexte académique</flux:heading>
            @if ($classe->programme)
                <dl class="grid gap-3 text-sm sm:grid-cols-4">
                    <div><dt class="text-zinc-500 dark:text-zinc-400">Niveau</dt><dd class="font-medium">{{ $classe->programme->niveau->value }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">Spécialité</dt><dd class="font-medium">{{ $classe->programme->specialite?->intitule ?? '—' }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">Année universitaire</dt><dd class="font-medium">{{ $classe->programme->anneeUniversitaire?->libelle ?? '—' }}</dd></div>
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">Programme</dt>
                        <dd class="flex items-center gap-2">
                            <x-ui.badge-programme :statut="$classe->programme->statut" />
                            @can('view', $classe->programme)
                                <flux:link :href="route('programmes.show', $classe->programme)" wire:navigate class="text-sm">Ouvrir</flux:link>
                            @endcan
                        </dd>
                    </div>
                </dl>
            @else
                <flux:text>Cette classe n'est rattachée à aucun programme : les notes ne peuvent pas y être saisies.</flux:text>
            @endif
        </div>
    </div>

    @can('viewAny', App\Models\Etudiant::class)
    <div class="app-card">
        <div class="flex flex-wrap items-center gap-3 app-toolbar">
            <flux:heading size="lg">Étudiants</flux:heading>
            <flux:spacer />
            @if ($classe->actif)
                @can('inscriptions.gerer')
                    <flux:button size="sm" variant="primary" icon="user-plus" wire:click="ouvrirInscription">Inscrire un étudiant</flux:button>
                @endcan
            @endif
        </div>

        <div wire:loading.class="opacity-60" wire:target="gotoPage,nextPage,previousPage" class="transition-opacity">
            @if ($this->etudiants->isEmpty())
                <x-ui.empty-state icon="users" title="Aucun étudiant" description="Aucun étudiant n'a cette classe comme classe courante." />
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Étudiant</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">E-mail</flux:table.column>
                            <flux:table.column>Inscription</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->etudiants as $etudiant)
                                <flux:table.row :key="$etudiant->id">
                                    <flux:table.cell variant="strong">
                                        @can('view', $etudiant)
                                            <flux:link :href="route('etudiants.show', $etudiant)" wire:navigate>{{ $etudiant->nom }} {{ $etudiant->prenom }}</flux:link>
                                        @else
                                            {{ $etudiant->nom }} {{ $etudiant->prenom }}
                                        @endcan
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell">{{ $etudiant->email }}</flux:table.cell>
                                    <flux:table.cell>
                                        @if ($etudiant->inscriptionActive)
                                            <flux:badge size="sm" color="green">Active · {{ $etudiant->inscriptionActive->anneeUniversitaire?->libelle }}</flux:badge>
                                            @if ($etudiant->inscriptionActive->classe_id !== $classe->id)
                                                <flux:badge size="sm" color="amber">Autre classe</flux:badge>
                                            @endif
                                        @else
                                            <flux:badge size="sm" color="zinc">Sans inscription active</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                <flux:pagination :paginator="$this->etudiants" class="app-card-footer" />
            @endif
        </div>
    </div>
    @endcan

    <flux:modal name="classe-edition" class="w-full md:w-lg">
        <form wire:submit="modifier" class="space-y-6">
            <div>
                <flux:heading size="lg">Modifier la classe</flux:heading>
                <flux:subheading>Les inscriptions passées gardent leur programme. Le programme d'une classe qui a déjà des étudiants ne peut plus changer.</flux:subheading>
            </div>

            <flux:input wire:model="code" label="Code" required maxlength="30" autocomplete="off" />
            <flux:input wire:model="nom" label="Nom" required maxlength="100" autocomplete="off" />

            <flux:select wire:model="programme_id" label="Programme">
                <flux:select.option value="">Aucun</flux:select.option>
                @if ($classe->programme && ! $classe->programme->estValide())
                    <flux:select.option :value="$classe->programme->id">{{ $classe->programme->libelleCourt() }} (actuel)</flux:select.option>
                @endif
                @foreach ($this->programmesValides as $programme)
                    <flux:select.option :value="$programme->id" wire:key="edit-prog-{{ $programme->id }}">{{ $programme->libelleCourt() }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="modifier">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-modal name="classe-statut" :title="$classe->actif ? 'Archiver cette classe ?' : 'Réactiver cette classe ?'" :confirm-label="$classe->actif ? 'Archiver' : 'Réactiver'" wire:click="changerStatut">
        @if ($classe->actif)
            La classe {{ $classe->code }} n'acceptera plus de nouvelle inscription. Son historique, ses étudiants et leurs notes sont conservés.
            L'archivage est refusé tant que des inscriptions actives y sont ouvertes.
        @else
            La classe {{ $classe->code }} acceptera de nouveau des inscriptions.
        @endif
    </x-ui.confirm-modal>

    <flux:modal name="classe-inscription" class="w-full md:w-lg">
        <form wire:submit="inscrire" class="space-y-6">
            <div>
                <flux:heading size="lg">Inscrire un étudiant dans {{ $classe->code }}</flux:heading>
                <flux:subheading>Seuls les étudiants sans inscription active sont proposés. Pour un étudiant déjà inscrit, changez sa classe depuis sa fiche (transfert).</flux:subheading>
            </div>

            <flux:input wire:model.live.debounce.300ms="rechercheEtudiant" icon="magnifying-glass" label="Rechercher" placeholder="Nom, prénom ou e-mail" autocomplete="off" />

            <flux:select wire:model="etudiant_id" label="Étudiant" required>
                <flux:select.option value="">Choisir un étudiant</flux:select.option>
                @foreach ($this->candidats as $candidat)
                    <flux:select.option :value="$candidat->id" wire:key="cand-{{ $candidat->id }}">{{ $candidat->nom }} {{ $candidat->prenom }} — {{ $candidat->email }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="annee_universitaire_id" label="Année universitaire" required>
                @foreach ($this->annees as $annee)
                    <flux:select.option :value="$annee->id" wire:key="annee-{{ $annee->id }}">{{ $annee->libelle }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="motif" label="Motif" description="Facultatif (redoublement, arrivée en cours d'année…)." maxlength="255" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="inscrire">Inscrire</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
