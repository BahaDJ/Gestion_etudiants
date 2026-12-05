<?php

use App\Enums\Niveau;
use App\Enums\RegimeEvaluation;
use App\Exceptions\ConflitAcademiqueException;
use App\Models\AnneeUniversitaire;
use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\Specialite;
use App\Models\UniteEnseignement;
use App\Services\EditionProgrammeService;
use App\Services\ProgrammeService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Éditeur de brouillon d'un programme : identité, UE et ECUE. Toute écriture passe par EditionProgrammeService
 * (verrou, statut « brouillon » ou « à corriger », journal). La soumission à la revue reste sur la page du
 * programme (cycle de vie, ProgrammeService::changerStatut).
 */
new #[Title('Édition du programme')] class extends Component {
    private const CHAMPS_UE = ['code', 'intitule', 'semestre', 'credits', 'coefficient', 'optionnelle', 'regime'];

    private const CHAMPS_ECUE = ['ordre', 'code_ecue', 'heures_cours', 'heures_td', 'heures_tp', 'heures_autres', 'credits', 'coefficient', 'regime'];

    #[Locked]
    public int $programmeId;

    /** @var array{niveau: string, specialite_id: string, annee_universitaire_id: string} */
    public array $infos = ['niveau' => '', 'specialite_id' => '', 'annee_universitaire_id' => ''];

    #[Locked]
    public ?int $ueId = null;

    /** @var array<string, mixed> */
    public array $ue = [];

    #[Locked]
    public ?int $ecueUniteId = null;

    #[Locked]
    public ?int $ecueId = null;

    public string $matiere_id = '';

    /** @var array<string, mixed> */
    public array $ecue = [];

    #[Locked]
    public ?int $suppressionUeId = null;

    #[Locked]
    public ?int $retraitEcueId = null;

    public function mount(Programme $programme): void
    {
        Gate::authorize('modifier', $programme);

        $this->programmeId = $programme->id;
        $this->chargerInfos();
    }

    #[Computed]
    public function programme(): Programme
    {
        return app(ProgrammeService::class)->charger(Programme::query()->findOrFail($this->programmeId));
    }

    #[Computed]
    public function editable(): bool
    {
        return $this->programme->statut->editableEnBrouillon();
    }

    /**
     * @return Collection<int, Specialite>
     */
    #[Computed]
    public function specialites(): Collection
    {
        return Specialite::query()->where('actif', true)->orWhere('id', $this->programme->specialite_id)->orderBy('intitule')->get(['id', 'code', 'intitule']);
    }

    /**
     * @return Collection<int, AnneeUniversitaire>
     */
    #[Computed]
    public function annees(): Collection
    {
        return AnneeUniversitaire::query()->orderByDesc('date_debut')->get(['id', 'libelle', 'actif']);
    }

    /**
     * @return Collection<int, Matiere>
     */
    #[Computed]
    public function matieres(): Collection
    {
        return Matiere::query()->orderByRaw('lower(intitule)')->get(['id', 'intitule']);
    }

    public function enregistrerInfos(): void
    {
        $this->executer('infos', fn () => app(EditionProgrammeService::class)->modifierInformations($this->programmeAutorise(), [
            'niveau' => $this->infos['niveau'],
            'specialite_id' => $this->vide($this->infos['specialite_id']),
            'annee_universitaire_id' => $this->vide($this->infos['annee_universitaire_id']),
        ]), 'Informations enregistrées.');
    }

    public function ouvrirUe(?int $id = null): void
    {
        $this->programmeAutorise();
        $this->resetValidation();
        $unite = $id === null ? null : $this->uniteDuProgramme($id);
        $this->ueId = $unite?->id;
        $this->ue = [
            'code' => $unite?->code ?? '',
            'intitule' => $unite?->intitule ?? '',
            'semestre' => (string) ($unite?->semestre ?? $this->programme->niveau->semestres()[0]),
            'credits' => (string) ($unite?->credits ?? ''),
            'coefficient' => $this->decimal($unite?->coefficient),
            'optionnelle' => (bool) ($unite?->optionnelle ?? false),
            'regime' => $unite?->regime?->value ?? '',
        ];
        Flux::modal('edition-ue')->show();
    }

    public function enregistrerUe(): void
    {
        $donnees = $this->nettoyer($this->ue, self::CHAMPS_UE);
        $service = app(EditionProgrammeService::class);

        $ok = $this->executer('ue', fn () => $this->ueId === null
            ? $service->ajouterUnite($this->programmeAutorise(), $donnees)
            : $service->modifierUnite($this->uniteDuProgramme($this->ueId), $donnees), $this->ueId === null ? 'UE ajoutée.' : 'UE modifiée.');

        if ($ok) {
            Flux::modal('edition-ue')->close();
        }
    }

    public function demanderSuppressionUe(int $id): void
    {
        $this->programmeAutorise();
        $this->suppressionUeId = $this->uniteDuProgramme($id)->id;
        Flux::modal('suppression-ue')->show();
    }

    public function supprimerUe(): void
    {
        Flux::modal('suppression-ue')->close();
        $this->executer('ue', fn () => app(EditionProgrammeService::class)->supprimerUnite($this->uniteDuProgramme((int) $this->suppressionUeId)), 'UE supprimée.');
        $this->suppressionUeId = null;
    }

    public function ouvrirEcue(int $uniteId, ?int $id = null): void
    {
        $this->programmeAutorise();
        $this->resetValidation();
        $unite = $this->uniteDuProgramme($uniteId);
        $ecue = $id === null ? null : $this->ecueDuProgramme($id);
        $this->ecueUniteId = $unite->id;
        $this->ecueId = $ecue?->id;
        $this->matiere_id = (string) ($ecue?->matiere_id ?? '');
        $this->ecue = [
            'ordre' => (string) ($ecue?->ordre ?? ((int) $unite->matieres()->max('ordre') + 1)),
            'code_ecue' => $ecue?->code_ecue ?? '',
            'heures_cours' => $this->decimal($ecue?->heures_cours),
            'heures_td' => $this->decimal($ecue?->heures_td),
            'heures_tp' => $this->decimal($ecue?->heures_tp),
            'heures_autres' => $this->decimal($ecue?->heures_autres),
            'credits' => (string) ($ecue?->credits ?? ''),
            'coefficient' => $this->decimal($ecue?->coefficient),
            'regime' => $ecue?->regime?->value ?? '',
        ];
        Flux::modal('edition-ecue')->show();
    }

    public function enregistrerEcue(): void
    {
        $donnees = $this->nettoyer($this->ecue, self::CHAMPS_ECUE);
        $service = app(EditionProgrammeService::class);

        if ($this->ecueId === null) {
            $this->validate(['matiere_id' => ['required', 'integer', 'exists:matieres,id']], ['matiere_id.required' => 'Choisissez une matière.', 'matiere_id.exists' => 'Cette matière n\'existe pas.'], ['matiere_id' => 'matière']);
        }

        $ok = $this->executer('ecue', fn () => $this->ecueId === null
            ? $service->ajouterMatiere($this->uniteDuProgramme((int) $this->ecueUniteId), Matiere::query()->findOrFail((int) $this->matiere_id), $donnees)
            : $service->modifierMatiere($this->ecueDuProgramme($this->ecueId), $donnees), $this->ecueId === null ? 'Matière ajoutée à l\'UE.' : 'Matière modifiée.');

        if ($ok) {
            Flux::modal('edition-ecue')->close();
        }
    }

    public function demanderRetraitEcue(int $id): void
    {
        $this->programmeAutorise();
        $this->retraitEcueId = $this->ecueDuProgramme($id)->id;
        Flux::modal('retrait-ecue')->show();
    }

    public function retirerEcue(): void
    {
        Flux::modal('retrait-ecue')->close();
        $this->executer('ecue', fn () => app(EditionProgrammeService::class)->retirerMatiere($this->ecueDuProgramme((int) $this->retraitEcueId)), 'Matière retirée de l\'UE.');
        $this->retraitEcueId = null;
    }

    #[Computed]
    public function ueASupprimer(): ?UniteEnseignement
    {
        return $this->suppressionUeId === null ? null : UniteEnseignement::query()->find($this->suppressionUeId);
    }

    #[Computed]
    public function ecueARetirer(): ?ProgrammeMatiere
    {
        return $this->retraitEcueId === null ? null : ProgrammeMatiere::query()->with('matiere')->find($this->retraitEcueId);
    }

    /** Revérifie le droit à chaque action : la page n'est jamais une autorisation. */
    private function programmeAutorise(): Programme
    {
        $programme = Programme::query()->findOrFail($this->programmeId);
        Gate::authorize('modifier', $programme);

        return $programme;
    }

    /** Empêche d'agir sur l'UE d'un autre programme en manipulant l'identifiant. */
    private function uniteDuProgramme(int $id): UniteEnseignement
    {
        $this->programmeAutorise();

        return UniteEnseignement::query()->where('programme_id', $this->programmeId)->findOrFail($id);
    }

    private function ecueDuProgramme(int $id): ProgrammeMatiere
    {
        $this->programmeAutorise();

        return ProgrammeMatiere::query()->whereHas('unite', fn ($q) => $q->where('programme_id', $this->programmeId))->with('unite', 'matiere')->findOrFail($id);
    }

    /**
     * Exécute une écriture du service ; ses erreurs de validation s'affichent sous les champs du formulaire
     * (préfixe), un refus de statut ou un conflit en notification.
     */
    private function executer(string $prefixe, \Closure $ecriture, string $succes): bool
    {
        // Les erreurs viennent du service (pas de $this->validate()) : celles d'une tentative précédente sont effacées.
        $this->resetErrorBag();

        try {
            $ecriture();
        } catch (ValidationException $e) {
            $erreurs = $e->errors();
            $globales = array_intersect_key($erreurs, array_flip(['statut', 'unite', 'ecue']));

            if ($globales !== []) {
                Flux::toast(variant: 'danger', heading: 'Modification refusée', text: (string) collect($globales)->flatten()->first());

                return false;
            }

            $cle = fn (string $champ): string => $prefixe === 'ecue' && $champ === 'matiere_id' ? 'matiere_id' : "{$prefixe}.{$champ}";

            throw ValidationException::withMessages(collect($erreurs)->mapWithKeys(fn ($messages, $champ) => [$cle((string) $champ) => $messages])->all());
        } catch (ConflitAcademiqueException $e) {
            Flux::toast(variant: 'danger', heading: 'Modification refusée', text: $e->getMessage());

            return false;
        }

        unset($this->programme, $this->editable, $this->ueASupprimer, $this->ecueARetirer);
        $this->chargerInfos();
        Flux::toast(variant: 'success', text: $succes);

        return true;
    }

    private function chargerInfos(): void
    {
        $programme = $this->programme;
        $this->infos = [
            'niveau' => $programme->niveau->value,
            'specialite_id' => (string) ($programme->specialite_id ?? ''),
            'annee_universitaire_id' => (string) ($programme->annee_universitaire_id ?? ''),
        ];
    }

    /**
     * Chaînes vides du formulaire → null (jamais 0 : une valeur inconnue reste inconnue).
     *
     * @param  array<string, mixed>  $valeurs
     * @param  list<string>  $champs
     * @return array<string, mixed>
     */
    private function nettoyer(array $valeurs, array $champs): array
    {
        $propres = [];

        foreach ($champs as $champ) {
            $valeur = $valeurs[$champ] ?? null;
            $propres[$champ] = is_string($valeur) ? $this->vide(trim($valeur)) : $valeur;
        }

        return $propres;
    }

    private function vide(string $valeur): ?string
    {
        return $valeur === '' ? null : $valeur;
    }

    private function decimal(?string $valeur): string
    {
        return $valeur === null ? '' : rtrim(rtrim($valeur, '0'), '.');
    }
}; ?>

<div>
    @php
        $programme = $this->programme;
        $intitule = $programme->niveau->value.($programme->specialite ? ' · '.$programme->specialite->intitule : '');
        $semestres = $programme->niveau->semestres();
    @endphp

    <x-ui.page-header
        :title="'Édition — '.$intitule"
        description="Identité du programme, unités d'enseignement (UE) et matières (ECUE)."
        :breadcrumbs="[['label' => 'Programmes', 'href' => route('programmes.index')], ['label' => $intitule, 'href' => route('programmes.show', $programme)], ['label' => 'Édition']]"
    >
        <x-slot:actions>
            <x-ui.badge-programme :statut="$programme->statut" />
            <flux:button icon="arrow-left" :href="route('programmes.show', $programme)" wire:navigate>Retour au programme</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (! $this->editable)
        <flux:callout icon="lock-closed" variant="secondary" class="mb-6">
            <flux:callout.heading>Programme non modifiable ici</flux:callout.heading>
            <flux:callout.text>
                Ce programme est « {{ $programme->statut->libelle() }} ». Seuls les brouillons et les programmes renvoyés en correction se modifient dans l'éditeur.
                Le cycle de vie se gère depuis la page du programme.
            </flux:callout.text>
        </flux:callout>
    @else
        <flux:callout icon="information-circle" variant="secondary" class="mb-6">
            <flux:callout.text>
                Chaque modification est enregistrée immédiatement et journalisée. Une fois le programme soumis à la revue, sa structure est figée.
                @if ($programme->statut === App\Enums\StatutProgramme::ACorriger)
                    Programme renvoyé en correction : corrigez puis soumettez-le de nouveau depuis la page du programme.
                @endif
            </flux:callout.text>
        </flux:callout>

        <form wire:submit="enregistrerInfos" class="p-5 mb-6 space-y-4 app-card">
            <flux:heading size="lg">Identité du programme</flux:heading>
            <div class="grid gap-4 md:grid-cols-3">
                <flux:select wire:model="infos.niveau" label="Niveau" required>
                    @foreach (Niveau::cases() as $niveau)
                        <flux:select.option :value="$niveau->value">{{ $niveau->value }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="infos.specialite_id" label="Spécialité">
                    <flux:select.option value="">Non définie</flux:select.option>
                    @foreach ($this->specialites as $specialite)
                        <flux:select.option :value="$specialite->id" wire:key="spec-{{ $specialite->id }}">{{ $specialite->intitule }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="infos.annee_universitaire_id" label="Année universitaire">
                    <flux:select.option value="">Non définie (modèle)</flux:select.option>
                    @foreach ($this->annees as $annee)
                        <flux:select.option :value="$annee->id" wire:key="annee-{{ $annee->id }}">{{ $annee->libelle }}@if (! $annee->actif) (inactive)@endif</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:text class="text-sm">Spécialité et année sont exigées pour l'approbation et l'activation, pas pour un brouillon.</flux:text>
            <div class="flex flex-wrap items-center gap-3">
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="enregistrerInfos">Enregistrer l'identité</flux:button>
                <span wire:dirty wire:target="infos" class="text-sm text-amber-700 dark:text-amber-400">Modifications non enregistrées</span>
            </div>
        </form>
    @endif

    @foreach ($semestres as $semestre)
        @php($unites = $programme->unites->where('semestre', $semestre))
        <section class="mb-6 app-card" aria-labelledby="semestre-{{ $semestre }}">
            <div class="flex flex-wrap items-center gap-3 app-toolbar">
                <flux:heading size="lg" id="semestre-{{ $semestre }}">Semestre {{ $semestre }}</flux:heading>
                <flux:spacer />
            </div>

            @if ($unites->isEmpty())
                <x-ui.empty-state icon="squares-2x2" title="Aucune UE" description="Aucune unité d'enseignement pour ce semestre." />
            @endif

            @foreach ($unites as $unite)
                <div class="px-5 py-4 border-t border-line" wire:key="ue-{{ $unite->id }}">
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-0">
                            <flux:heading>{{ $unite->code }} — {{ $unite->intitule }}</flux:heading>
                            <flux:text class="text-sm tabular">
                                Crédits : {{ $unite->credits ?? '—' }} · Coefficient : {{ $unite->coefficient === null ? '—' : number_format((float) $unite->coefficient, 2, ',', ' ') }}
                                @if ($unite->optionnelle) · Optionnelle @endif
                                @if ($unite->regime) · {{ $unite->regime->value === 'mixte' ? 'Régime mixte' : 'Contrôle continu' }} @endif
                            </flux:text>
                        </div>
                        <flux:spacer />
                        @if ($this->editable)
                            <div class="flex flex-wrap gap-2">
                                <flux:button size="sm" icon="plus" wire:click="ouvrirEcue({{ $unite->id }})">Ajouter une matière</flux:button>
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="ouvrirUe({{ $unite->id }})" aria-label="Modifier l'UE {{ $unite->code }}" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="demanderSuppressionUe({{ $unite->id }})" aria-label="Supprimer l'UE {{ $unite->code }}" />
                            </div>
                        @endif
                    </div>

                    @if ($unite->matieres->isEmpty())
                        <flux:text class="mt-3 text-sm">Aucune matière dans cette UE.</flux:text>
                    @else
                        <div class="mt-3 overflow-x-auto">
                            <flux:table>
                                <flux:table.columns>
                                    <flux:table.column class="w-12">Ordre</flux:table.column>
                                    <flux:table.column>Matière</flux:table.column>
                                    <flux:table.column class="hidden sm:table-cell">Code ECUE</flux:table.column>
                                    <flux:table.column class="hidden md:table-cell" align="end">Heures (C / TD / TP / autres)</flux:table.column>
                                    <flux:table.column align="end">Crédits</flux:table.column>
                                    <flux:table.column align="end">Coef.</flux:table.column>
                                    @if ($this->editable)
                                        <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                                    @endif
                                </flux:table.columns>
                                <flux:table.rows>
                                    @foreach ($unite->matieres as $ecue)
                                        @php($h = fn ($v) => $v === null ? '—' : rtrim(rtrim((string) $v, '0'), '.'))
                                        <flux:table.row :key="'ecue-'.$ecue->id">
                                            <flux:table.cell class="tabular">{{ $ecue->ordre }}</flux:table.cell>
                                            <flux:table.cell variant="strong">{{ $ecue->matiere?->intitule }}</flux:table.cell>
                                            <flux:table.cell class="hidden sm:table-cell">{{ $ecue->code_ecue ?? '—' }}</flux:table.cell>
                                            <flux:table.cell class="hidden md:table-cell tabular" align="end">{{ $h($ecue->heures_cours) }} / {{ $h($ecue->heures_td) }} / {{ $h($ecue->heures_tp) }} / {{ $h($ecue->heures_autres) }}</flux:table.cell>
                                            <flux:table.cell class="tabular" align="end">{{ $ecue->credits ?? '—' }}</flux:table.cell>
                                            <flux:table.cell class="tabular" align="end">{{ $ecue->coefficient === null ? '—' : number_format((float) $ecue->coefficient, 2, ',', ' ') }}</flux:table.cell>
                                            @if ($this->editable)
                                                <flux:table.cell align="end">
                                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="ouvrirEcue({{ $unite->id }}, {{ $ecue->id }})" aria-label="Modifier {{ $ecue->matiere?->intitule }}" />
                                                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="demanderRetraitEcue({{ $ecue->id }})" aria-label="Retirer {{ $ecue->matiere?->intitule }}" />
                                                </flux:table.cell>
                                            @endif
                                        </flux:table.row>
                                    @endforeach
                                </flux:table.rows>
                            </flux:table>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endforeach

    @if ($this->editable)
        <flux:button variant="primary" icon="plus" wire:click="ouvrirUe">Ajouter une UE</flux:button>
    @endif

    <flux:modal name="edition-ue" class="w-full md:w-xl">
        <form wire:submit="enregistrerUe" class="space-y-5">
            <flux:heading size="lg">{{ $ueId === null ? 'Nouvelle UE' : 'Modifier l\'UE' }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="ue.code" label="Code" required maxlength="30" autocomplete="off" />
                <div class="sm:col-span-2"><flux:input wire:model="ue.intitule" label="Intitulé" required maxlength="150" autocomplete="off" /></div>
                <flux:select wire:model="ue.semestre" label="Semestre" required>
                    @foreach ($semestres as $s)
                        <flux:select.option :value="$s">Semestre {{ $s }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="ue.credits" type="number" min="0" max="60" label="Crédits" description="Vide = inconnu." />
                <flux:input wire:model="ue.coefficient" type="number" step="0.01" min="0.01" max="99.99" inputmode="decimal" label="Coefficient" description="Vide = inconnu." />
                <flux:select wire:model="ue.regime" label="Régime">
                    <flux:select.option value="">Non précisé</flux:select.option>
                    @foreach (RegimeEvaluation::cases() as $regime)
                        <flux:select.option :value="$regime->value">{{ $regime === RegimeEvaluation::Mixte ? 'Mixte' : 'Contrôle continu' }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="flex items-end sm:col-span-2"><flux:checkbox wire:model="ue.optionnelle" label="UE optionnelle" /></div>
            </div>
            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="enregistrerUe">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="edition-ecue" class="w-full md:w-2xl">
        <form wire:submit="enregistrerEcue" class="space-y-5">
            <flux:heading size="lg">{{ $ecueId === null ? 'Ajouter une matière à l\'UE' : 'Modifier la matière' }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-4">
                <div class="sm:col-span-3">
                    <flux:select wire:model="matiere_id" label="Matière" :disabled="$ecueId !== null" required>
                        <flux:select.option value="">Choisir une matière</flux:select.option>
                        @foreach ($this->matieres as $matiere)
                            <flux:select.option :value="$matiere->id" wire:key="mat-{{ $matiere->id }}">{{ $matiere->intitule }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:input wire:model="ecue.ordre" type="number" min="1" label="Ordre" required />
                <flux:input wire:model="ecue.code_ecue" label="Code ECUE" maxlength="30" autocomplete="off" />
                <flux:input wire:model="ecue.credits" type="number" min="0" max="60" label="Crédits" />
                <flux:input wire:model="ecue.coefficient" type="number" step="0.01" min="0.01" max="99.99" inputmode="decimal" label="Coefficient" />
                <flux:select wire:model="ecue.regime" label="Régime">
                    <flux:select.option value="">Non précisé</flux:select.option>
                    @foreach (RegimeEvaluation::cases() as $regime)
                        <flux:select.option :value="$regime->value">{{ $regime === RegimeEvaluation::Mixte ? 'Mixte' : 'Contrôle continu' }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="ecue.heures_cours" type="number" step="0.01" min="0" label="Heures de cours" />
                <flux:input wire:model="ecue.heures_td" type="number" step="0.01" min="0" label="Heures de TD" />
                <flux:input wire:model="ecue.heures_tp" type="number" step="0.01" min="0" label="Heures de TP" />
                <flux:input wire:model="ecue.heures_autres" type="number" step="0.01" min="0" label="Autres heures" />
            </div>
            <flux:text class="text-sm">Un champ laissé vide reste « inconnu » (jamais 0). Les règles d'évaluation ne se modifient pas ici.</flux:text>
            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="enregistrerEcue">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-modal name="suppression-ue" title="Supprimer cette UE ?" wire:click="supprimerUe">
        @if ($this->ueASupprimer)
            L'UE « {{ $this->ueASupprimer->code }} — {{ $this->ueASupprimer->intitule }} » sera supprimée. La suppression est refusée si elle contient encore des matières.
        @endif
    </x-ui.confirm-modal>

    <x-ui.confirm-modal name="retrait-ecue" title="Retirer cette matière de l'UE ?" confirm-label="Retirer" wire:click="retirerEcue">
        @if ($this->ecueARetirer)
            « {{ $this->ecueARetirer->matiere?->intitule }} » sera retirée de l'UE avec ses règles d'évaluation. La matière elle-même n'est pas supprimée.
            Le retrait est refusé si des notes ou des affectations d'enseignants y sont rattachées.
        @endif
    </x-ui.confirm-modal>
</div>
