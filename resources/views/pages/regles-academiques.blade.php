<?php

use App\Enums\StatutRegleAcademique;
use App\Enums\TypeNote;
use App\Models\AnneeUniversitaire;
use App\Models\ComposanteEvaluation;
use App\Models\Programme;
use App\Models\RegleAcademique;
use App\Services\RegleAcademiqueService;
use App\Support\ParametresAcademiques;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Versions de règles de calcul académique (par année universitaire) et diagnostic de configuration des programmes.
 * Toute règle laissée « non décidée » rend le niveau concerné non calculable : rien n'est supposé.
 * Règles métier (validation, immuabilité, approbation par un autre compte, journal) : RegleAcademiqueService.
 */
new #[Title('Règles académiques')] class extends Component {
    #[Locked]
    public ?int $versionId = null;

    public string $annee_id = '';

    public string $libelle = '';

    public string $source = '';

    /** @var array<string, mixed> */
    public array $p = [];

    /** Une mention par ligne : « seuil = libellé ». */
    public string $mentions = '';

    /** Décision explicite « aucune mention » (sinon, liste vide = non décidé). */
    public bool $sans_mention = false;

    public string $applicable_du = '';

    public string $applicable_au = '';

    #[Locked]
    public ?int $renvoiId = null;

    public string $motif_renvoi = '';

    public string $programme_diagnostic = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', RegleAcademique::class);
        $this->programme_diagnostic = (string) (Programme::query()->orderByDesc('id')->value('id') ?? '');
    }

    /**
     * @return Collection<int, RegleAcademique>
     */
    #[Computed]
    public function versions(): Collection
    {
        return RegleAcademique::query()->with(['anneeUniversitaire:id,libelle', 'auteur:id,name', 'approbateur:id,name'])
            ->orderByDesc('annee_universitaire_id')->orderByDesc('version')->get();
    }

    /**
     * @return Collection<int, AnneeUniversitaire>
     */
    #[Computed]
    public function annees(): Collection
    {
        return AnneeUniversitaire::query()->orderByDesc('date_debut')->get();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function composantes(): array
    {
        return ComposanteEvaluation::query()->orderBy('id')->pluck('code')->all();
    }

    /**
     * @return Collection<int, Programme>
     */
    #[Computed]
    public function programmes(): Collection
    {
        return Programme::query()->with(['specialite', 'anneeUniversitaire'])->orderByDesc('id')->get();
    }

    /**
     * @return array{programme: Programme|null, version: RegleAcademique|null, problemes: list<array{niveau: string, code: string, probleme: string}>}
     */
    #[Computed]
    public function diagnostic(): array
    {
        $programme = $this->programmes->firstWhere('id', (int) $this->programme_diagnostic);

        if ($programme === null) {
            return ['programme' => null, 'version' => null, 'problemes' => []];
        }

        $service = app(RegleAcademiqueService::class);
        $version = $service->enVigueur($programme);

        return ['programme' => $programme, 'version' => $version, 'problemes' => $service->diagnostic($programme, $version)];
    }

    public function nouvelle(): void
    {
        Gate::authorize('create', RegleAcademique::class);
        $this->resetValidation();
        $this->versionId = null;
        $this->annee_id = (string) ($this->annees->first()?->id ?? '');
        $this->libelle = '';
        $this->source = '';
        $this->applicable_du = '';
        $this->applicable_au = '';
        $this->remplir([]);
        Flux::modal('regle-form')->show();
    }

    /**
     * Brouillon à modifier, ou copie d'une version existante (nouvelle version de la même année).
     */
    public function ouvrir(int $id, bool $copie = false): void
    {
        $version = RegleAcademique::query()->findOrFail($id);
        $copie ? Gate::authorize('create', RegleAcademique::class) : Gate::authorize('update', $version);
        $this->resetValidation();
        $this->versionId = $copie ? null : $version->id;
        $this->annee_id = (string) $version->annee_universitaire_id;
        $this->libelle = $copie ? $version->libelle.' (révision)' : $version->libelle;
        $this->source = (string) $version->source;
        $this->applicable_du = (string) $version->applicable_du?->toDateString();
        $this->applicable_au = (string) $version->applicable_au?->toDateString();
        $this->remplir($version->parametres);
        Flux::modal('regle-form')->show();
    }

    public function enregistrer(): void
    {
        $service = app(RegleAcademiqueService::class);
        $parametres = $this->parametres();

        if ($this->versionId === null) {
            Gate::authorize('create', RegleAcademique::class);
            $annee = AnneeUniversitaire::query()->find((int) $this->annee_id);

            if ($annee === null) {
                $this->addError('annee_id', 'Choisissez une année universitaire.');

                return;
            }

            $service->creer($annee, $this->libelle, $parametres, $this->source === '' ? null : $this->source, $this->applicable_du ?: null, $this->applicable_au ?: null);
        } else {
            $version = RegleAcademique::query()->findOrFail($this->versionId);
            Gate::authorize('update', $version);
            $service->modifier($version, $this->libelle, $parametres, $this->source === '' ? null : $this->source, $this->applicable_du ?: null, $this->applicable_au ?: null);
        }

        Flux::modal('regle-form')->close();
        unset($this->versions, $this->diagnostic);
        Flux::toast(variant: 'success', text: 'Version enregistrée (brouillon).');
    }

    public function soumettre(int $id): void
    {
        $version = RegleAcademique::query()->findOrFail($id);
        Gate::authorize('soumettre', $version);
        app(RegleAcademiqueService::class)->soumettre($version);
        unset($this->versions);
        Flux::toast(variant: 'success', text: "Version {$version->version} soumise : un autre administrateur académique doit l'approuver.");
    }

    public function ouvrirRenvoi(int $id): void
    {
        Gate::authorize('renvoyer', RegleAcademique::query()->findOrFail($id));
        $this->resetValidation();
        $this->renvoiId = $id;
        $this->motif_renvoi = '';
        Flux::modal('regle-renvoi')->show();
    }

    public function renvoyer(): void
    {
        $version = RegleAcademique::query()->findOrFail((int) $this->renvoiId);
        Gate::authorize('renvoyer', $version);
        app(RegleAcademiqueService::class)->renvoyer($version, $this->motif_renvoi);
        Flux::modal('regle-renvoi')->close();
        unset($this->versions);
    }

    public function approuver(int $id): void
    {
        $version = RegleAcademique::query()->findOrFail($id);
        Gate::authorize('approuver', $version);
        app(RegleAcademiqueService::class)->approuver($version);
        unset($this->versions, $this->diagnostic);
        Flux::toast(variant: 'success', text: "Version {$version->version} approuvée : elle s'applique désormais à son année.");
    }

    /**
     * Nombre de comptes pouvant approuver une version soumise (0 : second approbateur à désigner).
     */
    public function approbateurs(RegleAcademique $version): int
    {
        return app(RegleAcademiqueService::class)->approbateursPossibles($version)->count();
    }

    /**
     * @return list<string>
     */
    public function nonDecides(RegleAcademique $version): array
    {
        return app(RegleAcademiqueService::class)->parametresNonDecides($version);
    }

    /**
     * @param  array<string, mixed>  $brut
     */
    private function remplir(array $brut): void
    {
        $this->p = ['correspondance' => []];

        foreach (TypeNote::cases() as $type) {
            $this->p['correspondance'][$type->value] = (string) ($brut['correspondance'][$type->value] ?? '');
        }

        foreach (['combinaison', 'dispense', 'ponderation_ue', 'ponderation_semestre', 'ponderation_annee', 'seuil_validation', 'compensation', 'arrondi_decimales', 'arrondi_mode',
            'controle_eligibilite', 'controle_effet', 'controle_composante', 'controle_absence', 'capitalisation', 'credits_compensation', 'progression', 'progression_credits_min'] as $cle) {
            $this->p[$cle] = (string) ($brut[$cle] ?? '');
        }

        $this->mentions = collect($brut['mentions'] ?? [])->map(fn (array $m): string => $m['seuil'].' = '.$m['libelle'])->implode("\n");
        $this->sans_mention = ($brut['mentions'] ?? null) === [];
    }

    /**
     * Champs vides → null (non décidé) ; mentions « seuil = libellé ».
     *
     * @return array<string, mixed>
     */
    private function parametres(): array
    {
        $vide = fn (mixed $v): mixed => $v === '' || $v === null ? null : $v;
        $parametres = ['correspondance' => array_map($vide, $this->p['correspondance'] ?? [])];

        foreach ($this->p as $cle => $valeur) {
            if ($cle !== 'correspondance') {
                $parametres[$cle] = $vide(is_string($valeur) ? trim($valeur) : $valeur);
            }
        }

        foreach (['arrondi_decimales', 'progression_credits_min'] as $entier) {
            if ($parametres[$entier] !== null && ctype_digit((string) $parametres[$entier])) {
                $parametres[$entier] = (int) $parametres[$entier];
            }
        }

        $mentions = [];

        foreach (preg_split('/\R/', trim($this->mentions)) ?: [] as $ligne) {
            if (trim($ligne) !== '') {
                [$seuil, $libelle] = array_pad(explode('=', $ligne, 2), 2, '');
                $mentions[] = ['seuil' => str_replace(',', '.', trim($seuil)), 'libelle' => trim($libelle)];
            }
        }

        $parametres['mentions'] = $mentions === [] ? ($this->sans_mention ? [] : null) : $mentions;

        return $parametres;
    }
}; ?>

<div>
    <x-ui.page-header title="Règles académiques" description="Versions des règles de calcul des moyennes et décisions, par année universitaire. Un paramètre non décidé n'est jamais supposé : le niveau concerné reste non calculable." :breadcrumbs="[['label' => 'Règles académiques']]">
        @can('create', App\Models\RegleAcademique::class)
            <x-slot:actions>
                <flux:button variant="primary" icon="plus" wire:click="nouvelle">Nouvelle version</flux:button>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <flux:callout icon="scale" variant="secondary" class="mb-6">
        <flux:callout.text>
            Les seuils, pondérations, compensations et mentions ne sont pas fixés par l'application : ils doivent provenir d'une décision de l'établissement (règlement des examens, arrêté du cursus).
            Indiquez la référence dans « Source ». Une version approuvée est immuable ; l'auteur ne peut pas approuver sa propre version.
        </flux:callout.text>
    </flux:callout>

    @if ($errors->has('parametres') || $errors->has('statut'))
        <flux:callout icon="exclamation-triangle" variant="danger" class="mb-6">
            <flux:callout.text>{{ $errors->first('parametres') ?: $errors->first('statut') }}</flux:callout.text>
        </flux:callout>
    @endif

    <section class="app-card" aria-label="Versions de règles">
        @if ($this->versions->isEmpty())
            <x-ui.empty-state icon="scale" title="Aucune version de règles" description="Aucun résultat ne peut être figé tant qu'aucune version n'est approuvée pour l'année du programme." />
        @else
            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Année</flux:table.column>
                        <flux:table.column>Version</flux:table.column>
                        <flux:table.column>Statut</flux:table.column>
                        <flux:table.column>Non décidé</flux:table.column>
                        <flux:table.column class="hidden md:table-cell">Traçabilité</flux:table.column>
                        <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->versions as $version)
                            @php($manquants = $this->nonDecides($version))
                            <flux:table.row :key="$version->id">
                                <flux:table.cell>{{ $version->anneeUniversitaire->libelle }}</flux:table.cell>
                                <flux:table.cell variant="strong">v{{ $version->version }} · {{ $version->libelle }}
                                    @if ($version->source)
                                        <flux:text class="text-xs">{{ $version->source }}</flux:text>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell><flux:badge size="sm" :color="$version->statut->couleur()">{{ $version->statut->libelle() }}</flux:badge></flux:table.cell>
                                <flux:table.cell>
                                    @if ($manquants === [])
                                        <flux:badge size="sm" color="green">Tout est décidé</flux:badge>
                                    @else
                                        <flux:tooltip :content="implode(' · ', $manquants)">
                                            <flux:badge size="sm" color="amber">{{ count($manquants) }} en attente</flux:badge>
                                        </flux:tooltip>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell class="hidden text-xs md:table-cell">
                                    Créée par {{ $version->auteur?->name ?? '—' }}
                                    @if ($version->approuvee_le)
                                        · approuvée par {{ $version->approbateur?->name ?? '—' }} le {{ $version->approuvee_le->format('d/m/Y') }}
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell align="end">
                                    <div class="flex justify-end gap-1">
                                        @can('update', $version)
                                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="ouvrir({{ $version->id }})">Modifier</flux:button>
                                        @endcan
                                        @can('soumettre', $version)
                                            <flux:button size="sm" variant="ghost" icon="paper-airplane" wire:click="soumettre({{ $version->id }})" :disabled="$manquants !== []">Soumettre</flux:button>
                                        @endcan
                                        @can('renvoyer', $version)
                                            <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="ouvrirRenvoi({{ $version->id }})">Renvoyer</flux:button>
                                        @endcan
                                        @can('approuver', $version)
                                            <flux:button size="sm" variant="primary" icon="check" wire:click="approuver({{ $version->id }})" wire:confirm="Approuver cette version ? Elle deviendra immuable et remplacera la version en vigueur de l'année.">Approuver</flux:button>
                                        @endcan
                                        @if ($version->statut === App\Enums\StatutRegleAcademique::Soumise && $this->approbateurs($version) === 0)
                                            <flux:tooltip content="Aucun autre administrateur académique actif : désignez formellement un second approbateur (rôle admin_academique attribué par un super-administrateur, journalisé). L'auteur ne peut jamais approuver.">
                                                <flux:badge size="sm" color="red" icon="exclamation-triangle">Second approbateur requis</flux:badge>
                                            </flux:tooltip>
                                        @endif
                                        @if ($version->statut !== App\Enums\StatutRegleAcademique::Brouillon)
                                            @can('create', App\Models\RegleAcademique::class)
                                                <flux:button size="sm" variant="ghost" icon="document-duplicate" wire:click="ouvrir({{ $version->id }}, true)">Réviser</flux:button>
                                            @endcan
                                        @endif
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
        @endif
    </section>

    <section class="app-card mt-6" aria-labelledby="diagnostic-titre">
        <header class="app-toolbar flex flex-wrap items-end gap-3">
            <div class="me-auto">
                <flux:heading id="diagnostic-titre" size="lg" level="2">Diagnostic de configuration</flux:heading>
                <flux:text class="text-sm">Éléments qui empêcheront un calcul, selon la version en vigueur de l'année du programme.</flux:text>
            </div>
            <flux:select wire:model.live="programme_diagnostic" label="Programme" class="max-w-sm">
                @foreach ($this->programmes as $programme)
                    <flux:select.option :value="$programme->id">{{ $programme->libelleCourt() }} · {{ $programme->anneeUniversitaire?->libelle ?? 'sans année' }}</flux:select.option>
                @endforeach
            </flux:select>
        </header>
        @php($d = $this->diagnostic)
        @if ($d['programme'] !== null)
            <div class="p-4">
                <flux:text class="mb-3 text-sm">
                    Version appliquée : {{ $d['version'] ? 'v'.$d['version']->version.' · '.$d['version']->libelle : 'aucune' }}
                    @can('voirProgramme', [App\Models\ResultatAcademique::class, $d['programme']])
                        · <flux:link :href="route('programmes.resultats', $d['programme'])" wire:navigate>Résultats du programme</flux:link>
                    @endcan
                </flux:text>
                @if ($d['problemes'] === [])
                    <flux:badge color="green" icon="check-circle">Aucun problème de configuration détecté</flux:badge>
                @else
                    <ul class="space-y-1 text-sm">
                        @foreach ($d['problemes'] as $probleme)
                            <li wire:key="diag-{{ $loop->index }}"><flux:badge size="sm" color="amber">{{ strtoupper($probleme['niveau']) }}</flux:badge> <span class="font-medium">{{ $probleme['code'] }}</span> — {{ $probleme['probleme'] }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </section>

    <flux:modal name="regle-form" class="w-full max-w-2xl">
        <form wire:submit="enregistrer" class="space-y-5">
            <flux:heading size="lg">{{ $versionId ? 'Modifier le brouillon' : 'Nouvelle version de règles' }}</flux:heading>
            <flux:text class="text-sm">Laisser un champ sur « Non décidé » : le moteur n'invente aucune valeur.</flux:text>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="annee_id" label="Année universitaire" :disabled="$versionId !== null">
                    @foreach ($this->annees as $annee)
                        <flux:select.option :value="$annee->id">{{ $annee->libelle }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="libelle" label="Libellé" required maxlength="150" />
            </div>
            <flux:textarea wire:model="source" label="Source (référence du texte ou de la décision)" rows="2" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="date" wire:model="applicable_du" label="Applicable du (facultatif)" />
                <flux:input type="date" wire:model="applicable_au" label="Applicable au (facultatif)" />
            </div>

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium">Évaluations (D02)</legend>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach (App\Enums\TypeNote::cases() as $type)
                        <flux:select wire:model="p.correspondance.{{ $type->value }}" label="{{ $type->value }} → composante">
                            <flux:select.option value="">Non décidé</flux:select.option>
                            @foreach ($this->composantes as $code)
                                <flux:select.option :value="$code">{{ $code }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endforeach
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:select wire:model="p.combinaison" label="Plusieurs notes d'une composante">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="moyenne_des_notes">Moyenne arithmétique des notes</flux:select.option>
                    </flux:select>
                    <flux:select wire:model="p.dispense" label="Dispense (D04)">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="exclure_composante">Exclure la composante, renormaliser les poids</flux:select.option>
                        <flux:select.option value="non_reconnue">Dispense non reconnue (ECUE non calculable)</flux:select.option>
                    </flux:select>
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium">Pondérations (D03)</legend>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach (['ponderation_ue' => 'ECUE dans l\'UE', 'ponderation_semestre' => 'UE dans le semestre'] as $cle => $label)
                        <flux:select wire:model="p.{{ $cle }}" :label="$label">
                            <flux:select.option value="">Non décidé</flux:select.option>
                            <flux:select.option value="coefficient">Coefficients</flux:select.option>
                            <flux:select.option value="credits">Crédits</flux:select.option>
                        </flux:select>
                    @endforeach
                    <flux:select wire:model="p.ponderation_annee" label="Semestres dans l'année">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="semestres_egaux">Semestres à poids égal</flux:select.option>
                        <flux:select.option value="credits">Crédits des semestres</flux:select.option>
                    </flux:select>
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium">Décisions et publication (D04, D05)</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input wire:model="p.seuil_validation" label="Seuil de validation (/20)" placeholder="Non décidé" inputmode="decimal" />
                    <flux:select wire:model="p.compensation" label="Compensation">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="aucune">Aucune</flux:select.option>
                        <flux:select.option value="semestre">Entre les UE d'un semestre</flux:select.option>
                        <flux:select.option value="annee">Entre toutes les unités de l'année</flux:select.option>
                    </flux:select>
                    <flux:input wire:model="p.arrondi_decimales" label="Décimales publiées (0–3)" placeholder="Non décidé" inputmode="numeric" />
                    <flux:select wire:model="p.arrondi_mode" label="Mode d'arrondi">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="demi_superieur">Au demi supérieur</flux:select.option>
                        <flux:select.option value="troncature">Troncature</flux:select.option>
                    </flux:select>
                </div>
                <flux:textarea wire:model="mentions" label="Mentions (une par ligne : seuil = libellé)" rows="3" placeholder="Non décidé" />
                <flux:checkbox wire:model="sans_mention" label="Décision : aucune mention (si la liste est vide)" />
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium">Session de contrôle (D-RESIT)</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:select wire:model="p.controle_eligibilite" label="Éligibilité">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="ecue_des_ue_non_validees">Tous les ECUE des UE non validées</flux:select.option>
                        <flux:select.option value="ecue_sous_seuil_des_ue_non_validees">ECUE sous le seuil des UE non validées</flux:select.option>
                    </flux:select>
                    <flux:select wire:model="p.controle_effet" label="Effet de la note de contrôle">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="remplace">Remplace la note de la session principale</flux:select.option>
                        <flux:select.option value="meilleure_note">Meilleure des deux notes</flux:select.option>
                    </flux:select>
                    <flux:select wire:model="p.controle_composante" label="Composante concernée">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        @foreach ($this->composantes as $code)
                            <flux:select.option :value="$code">{{ $code }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="p.controle_absence" label="Absence au contrôle">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="note_principale_conservee">Note de la session principale conservée</flux:select.option>
                        <flux:select.option value="incomplet">Évaluation incomplète</flux:select.option>
                    </flux:select>
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium">Capitalisation, crédits et passage (D-CAP, D-CRED, D-PROG)</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:select wire:model="p.capitalisation" label="UE capitalisables">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="aucune">Aucune capitalisation</flux:select.option>
                        <flux:select.option value="ue_validee">UE validées (y compris par compensation)</flux:select.option>
                        <flux:select.option value="ue_validee_hors_compensation">UE validées hors compensation</flux:select.option>
                    </flux:select>
                    <flux:select wire:model="p.credits_compensation" label="Crédits d'une UE compensée">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="acquis">Acquis</flux:select.option>
                        <flux:select.option value="non_acquis">Non acquis</flux:select.option>
                    </flux:select>
                    <flux:select wire:model="p.progression" label="Règle de passage">
                        <flux:select.option value="">Non décidé</flux:select.option>
                        <flux:select.option value="annee_validee">Année validée</flux:select.option>
                        <flux:select.option value="credits_minimum">Minimum de crédits acquis</flux:select.option>
                    </flux:select>
                    <flux:input wire:model="p.progression_credits_min" label="Crédits minimum (si applicable)" placeholder="Non décidé" inputmode="numeric" />
                </div>
            </fieldset>

            @if ($errors->any())
                <flux:callout icon="exclamation-triangle" variant="danger">
                    <flux:callout.text>{{ implode(' ', $errors->all()) }}</flux:callout.text>
                </flux:callout>
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Enregistrer le brouillon</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="regle-renvoi" class="w-full max-w-lg">
        <form wire:submit="renvoyer" class="space-y-4">
            <flux:heading size="lg">Renvoyer la version en brouillon</flux:heading>
            <flux:textarea wire:model="motif_renvoi" label="Motif" required rows="3" />
            <flux:error name="motif_renvoi" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Renvoyer</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
