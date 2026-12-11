<?php

use App\Models\Etudiant;
use App\Models\ResultatAcademique;
use App\Models\SaisieNote;
use App\Services\FeuilleNotesService;
use App\Services\ResultatsAcademiquesService;
use App\Support\NoeudResultat;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Notes publiées de l'étudiant connecté (fiche liée). Jamais de brouillon, de feuille soumise ou approuvée,
 * ni de commentaire de revue. Les seules moyennes affichées sont les résultats officiels FIGÉS (jamais un aperçu
 * ni une simulation) : ResultatsAcademiquesService::officielsPour.
 */
new #[Title('Mes notes')] class extends Component {
    #[Url]
    public string $annee = '';

    #[Url]
    public string $semestre = '';

    #[Url]
    public string $session = '';

    /** Résultat officiel dont le détail UE / ECUE est déplié (uniquement parmi les siens). */
    public ?int $detailId = null;

    public function basculerDetail(int $id): void
    {
        $this->detailId = $this->detailId === $id || ! $this->officiels->contains('id', $id) ? null : $id;
    }

    public function reinitialiser(): void
    {
        $this->reset('annee', 'semestre', 'session', 'detailId');
    }

    /**
     * Valeurs des filtres présentes dans les données de l'étudiant (aucun choix vide).
     *
     * @return array{annees: list<string>, semestres: list<int>}
     */
    #[Computed]
    public function choix(): array
    {
        $annees = $this->toutesSaisies->map(fn ($s) => $s->feuille->programmeMatiere->unite->programme->anneeUniversitaire?->libelle)
            ->merge($this->tousOfficiels->map(fn ($r) => $r->programme->anneeUniversitaire?->libelle))->filter()->unique()->sortDesc()->values()->all();
        $semestres = $this->toutesSaisies->map(fn ($s) => $s->feuille->programmeMatiere->unite->semestre)
            ->merge($this->tousOfficiels->map(fn ($r) => $r->periode === 'ANNEE' ? null : (int) substr($r->periode, 1)))->filter()->unique()->sort()->values()->all();

        return ['annees' => $annees, 'semestres' => $semestres];
    }

    public function filtresActifs(): bool
    {
        return $this->annee !== '' || $this->semestre !== '' || $this->session !== '';
    }

    #[Computed]
    public function etudiant(): ?Etudiant
    {
        return auth()->user()?->etudiant;
    }

    /**
     * @return Collection<int, SaisieNote>
     */
    #[Computed]
    public function toutesSaisies(): Collection
    {
        return $this->etudiant === null ? collect() : app(FeuilleNotesService::class)->publieesPour($this->etudiant);
    }

    /**
     * @return Collection<int, SaisieNote>
     */
    #[Computed]
    public function saisies(): Collection
    {
        return $this->toutesSaisies
            ->when($this->annee !== '', fn ($c) => $c->filter(fn ($s) => $s->feuille->programmeMatiere->unite->programme->anneeUniversitaire?->libelle === $this->annee))
            ->when($this->semestre !== '', fn ($c) => $c->filter(fn ($s) => (string) $s->feuille->programmeMatiere->unite->semestre === $this->semestre))
            ->when($this->session !== '', fn ($c) => $c->filter(fn ($s) => ($s->feuille->session_controle_id !== null) === ($this->session === 'controle')))
            ->values();
    }

    /**
     * @return Collection<int, ResultatAcademique>
     */
    #[Computed]
    public function tousOfficiels(): Collection
    {
        return $this->etudiant === null ? collect() : app(ResultatsAcademiquesService::class)->officielsPour($this->etudiant);
    }

    /**
     * @return Collection<int, ResultatAcademique>
     */
    #[Computed]
    public function officiels(): Collection
    {
        return $this->tousOfficiels
            ->when($this->annee !== '', fn ($c) => $c->filter(fn ($r) => $r->programme->anneeUniversitaire?->libelle === $this->annee))
            ->when($this->semestre !== '', fn ($c) => $c->filter(fn ($r) => $r->periode === 'S'.$this->semestre))
            ->when($this->session !== '', fn ($c) => $c->filter(fn ($r) => $r->session === $this->session))
            ->values();
    }

    /**
     * Détail UE / ECUE du résultat figé déplié (arbre aplati, sans le nœud racine).
     *
     * @return list<array{noeud: array<string, mixed>, profondeur: int}>
     */
    #[Computed]
    public function detail(): array
    {
        $resultat = $this->detailId === null ? null : $this->officiels->firstWhere('id', $this->detailId);
        $lignes = [];
        $aplatir = function (array $noeud, int $profondeur) use (&$aplatir, &$lignes): void {
            if ($profondeur > 0) {
                $lignes[] = ['noeud' => $noeud, 'profondeur' => $profondeur];
            }

            foreach ($noeud['enfants'] as $enfant) {
                $aplatir($enfant, $profondeur + 1);
            }
        };

        if ($resultat !== null) {
            $aplatir($resultat->detail['arbre'], 0);
        }

        return $lignes;
    }
}; ?>

<div>
    <x-ui.page-header title="Mes notes" description="Vos notes officielles, publiées après approbation." />

    @if ($this->etudiant !== null && ($this->toutesSaisies->isNotEmpty() || $this->tousOfficiels->isNotEmpty()))
        <div class="app-card mb-6 flex flex-wrap items-end gap-3 p-4" role="search" aria-label="Filtrer mes notes">
            <flux:select wire:model.live="annee" label="Année universitaire" class="max-w-48">
                <flux:select.option value="">Toutes</flux:select.option>
                @foreach ($this->choix['annees'] as $a)
                    <flux:select.option :value="$a">{{ $a }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="semestre" label="Semestre" class="max-w-40">
                <flux:select.option value="">Tous</flux:select.option>
                @foreach ($this->choix['semestres'] as $s)
                    <flux:select.option :value="$s">S{{ $s }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="session" label="Session" class="max-w-48">
                <flux:select.option value="">Toutes</flux:select.option>
                <flux:select.option value="principale">Session principale</flux:select.option>
                <flux:select.option value="controle">Session de contrôle</flux:select.option>
            </flux:select>
            @if ($this->filtresActifs())
                <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="reinitialiser">Réinitialiser</flux:button>
            @endif
        </div>
    @endif

    @if ($this->etudiant !== null && $this->tousOfficiels->isEmpty())
        <flux:callout icon="information-circle" variant="secondary" class="mb-6">
            <flux:callout.heading>Aucun résultat officiel pour l'instant</flux:callout.heading>
            <flux:callout.text>Les moyennes (ECUE, UE, semestre, année) ne sont affichées qu'une fois arrêtées par l'administration. Vos notes publiées restent consultables ci-dessous.</flux:callout.text>
        </flux:callout>
    @endif

    @if ($this->officiels->isNotEmpty())
        <section class="app-card mb-6" aria-labelledby="officiels-titre">
            <header class="app-toolbar">
                <flux:heading id="officiels-titre" size="lg" level="2">Résultats officiels</flux:heading>
                <flux:text class="text-sm">Résultats arrêtés par l'administration, avec la version des règles appliquée.</flux:text>
            </header>
            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Programme</flux:table.column>
                        <flux:table.column>Période</flux:table.column>
                        <flux:table.column>Session</flux:table.column>
                        <flux:table.column align="end">Moyenne /20</flux:table.column>
                        <flux:table.column>Décision</flux:table.column>
                        <flux:table.column class="hidden sm:table-cell">Règles</flux:table.column>
                        <flux:table.column><span class="sr-only">Détail</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->officiels as $resultat)
                            @php
                                $arbre = $resultat->detail['arbre'];
                                [$decisionLib, $decisionCouleur] = NoeudResultat::libelle($resultat->decision);
                            @endphp
                            <flux:table.row :key="'r'.$resultat->id">
                                <flux:table.cell>{{ $resultat->programme->libelleCourt() }} · {{ $resultat->programme->anneeUniversitaire?->libelle }}</flux:table.cell>
                                <flux:table.cell>{{ $resultat->periode === 'ANNEE' ? 'Année' : $resultat->periode }}</flux:table.cell>
                                <flux:table.cell>
                                    @if ($resultat->session === 'controle')
                                        <flux:badge size="sm" color="violet">Contrôle</flux:badge>
                                    @else
                                        <span class="text-sm">Principale</span>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell align="end" class="tabular font-semibold">{{ $arbre['moyenne'] !== null ? str_replace('.', ',', $arbre['moyenne']) : NoeudResultat::libelle($resultat->statut_calcul)[0] }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" :color="$decisionCouleur">{{ $decisionLib }}</flux:badge>
                                    @if ($arbre['mention'])
                                        <flux:badge size="sm" color="zinc">{{ $arbre['mention'] }}</flux:badge>
                                    @endif
                                    @if ($resultat->a_recalculer)
                                        <flux:badge size="sm" color="amber">En cours de révision</flux:badge>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell class="hidden text-xs sm:table-cell">v{{ $resultat->regleAcademique->version }} · {{ $resultat->figee_le->format('d/m/Y') }}</flux:table.cell>
                                <flux:table.cell align="end">
                                    <flux:button size="xs" variant="ghost" :icon="$detailId === $resultat->id ? 'chevron-up' : 'chevron-down'" wire:click="basculerDetail({{ $resultat->id }})" aria-expanded="{{ $detailId === $resultat->id ? 'true' : 'false' }}">Détail</flux:button>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
            @if ($this->officiels->contains('a_recalculer', true))
                <flux:text class="app-card-footer text-xs">« En cours de révision » : une donnée d'entrée a changé depuis l'arrêt de ce résultat ; il reste affiché tel qu'arrêté jusqu'à son recalcul par l'administration et ne doit pas être considéré comme définitif.</flux:text>
            @endif
        </section>

        @if ($this->detail !== [])
            <section class="app-card mb-6 p-4" aria-labelledby="detail-titre">
                <flux:heading id="detail-titre" size="lg" level="2">Détail par UE et ECUE (résultat arrêté)</flux:heading>
                <flux:text class="text-sm">Moyennes publiées par l'administration. Le poids indique le coefficient ou les crédits utilisés pour la pondération.</flux:text>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($this->detail as $ligne)
                        @php
                            $n = $ligne['noeud'];
                            $capitalisee = array_any($n['entrees'], fn (array $e): bool => isset($e['capitalisation']));
                        @endphp
                        <li wire:key="d-{{ $loop->index }}" style="padding-inline-start: {{ ($ligne['profondeur'] - 1) * 1.25 }}rem" class="{{ $n['niveau'] === 'ue' ? 'border-t border-line pt-2' : '' }}">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium">{{ $n['code'] }}</span>
                                <span class="text-zinc-500">{{ $n['libelle'] }}</span>
                                @if ($n['moyenne'] !== null)
                                    <span class="tabular font-semibold">{{ str_replace('.', ',', $n['moyenne']) }}</span>
                                @else
                                    <flux:badge size="sm" :color="NoeudResultat::libelle($n['statut'])[1]">{{ NoeudResultat::libelle($n['statut'])[0] }}</flux:badge>
                                @endif
                                @if ($n['poids'] !== null)
                                    <span class="text-xs text-zinc-500">poids {{ str_replace('.', ',', $n['poids']) }} ({{ $n['base_poids'] }})</span>
                                @endif
                                @if ($n['decision'] !== NoeudResultat::NON_DETERMINEE || $n['niveau'] === 'ue')
                                    <flux:badge size="sm" :color="NoeudResultat::libelle($n['decision'])[1]">{{ NoeudResultat::libelle($n['decision'])[0] }}</flux:badge>
                                @endif
                                @if ($capitalisee)
                                    <flux:badge size="sm" color="sky">Capitalisée</flux:badge>
                                @endif
                            </div>
                            @if ($n['moyenne'] === null || $n['decision'] === NoeudResultat::NON_DETERMINEE || $capitalisee)
                                @foreach ([...$n['explication'], ...$n['manquants']] as $texte)
                                    <flux:text class="text-xs">{{ $texte }}</flux:text>
                                @endforeach
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @elseif ($this->tousOfficiels->isNotEmpty())
        <flux:text class="mb-6">Aucun résultat officiel ne correspond aux filtres.</flux:text>
    @endif

    @if ($this->etudiant === null)
        <flux:callout icon="information-circle" variant="secondary">
            <flux:callout.heading>Aucune fiche étudiant liée</flux:callout.heading>
            <flux:callout.text>Votre compte n'est lié à aucune fiche étudiant. Contactez la scolarité.</flux:callout.text>
        </flux:callout>
    @elseif ($this->saisies->isEmpty())
        <div class="app-card">
            @if ($this->filtresActifs() && $this->toutesSaisies->isNotEmpty())
                <x-ui.empty-state icon="funnel" title="Aucune note pour ces filtres" description="Modifiez ou réinitialisez les filtres." />
            @else
                <x-ui.empty-state icon="clipboard-document-list" title="Aucune note publiée" description="Vos notes apparaîtront ici dès leur publication officielle. Les notes en cours de saisie ou de revue ne sont jamais affichées." />
            @endif
        </div>
    @else
        @php
            $parAnnee = $this->saisies->groupBy(fn ($s) => $s->feuille->programmeMatiere->unite->programme->anneeUniversitaire?->libelle ?? '—')->sortKeysDesc();
        @endphp

        @foreach ($parAnnee as $annee => $saisiesAnnee)
            <section class="mt-6 first:mt-0" wire:key="annee-{{ $annee }}" aria-label="Année {{ $annee }}">
                <flux:heading size="lg" level="2">Année universitaire {{ $annee }}</flux:heading>

                @foreach ($saisiesAnnee->groupBy(fn ($s) => $s->feuille->programme_matiere_id) as $pmId => $saisiesMatiere)
                    @php
                        $pm = $saisiesMatiere->first()->feuille->programmeMatiere;
                    @endphp
                    <article class="app-card mt-3" wire:key="pm-{{ $pmId }}">
                        <header class="app-toolbar flex flex-wrap items-center gap-2">
                            <div class="me-auto min-w-0">
                                <flux:heading>{{ $pm->matiere->intitule }}</flux:heading>
                                <flux:text class="text-sm">{{ $pm->code_ecue ?? '' }} {{ $pm->unite->code }} · S{{ $pm->unite->semestre }}</flux:text>
                            </div>
                            @foreach ($pm->regles as $regle)
                                <flux:badge size="sm" color="zinc">{{ $regle->composante->libelle }} {{ rtrim(rtrim((string) $regle->poids, '0'), '.') }} %</flux:badge>
                            @endforeach
                        </header>
                        <div class="overflow-x-auto">
                            <flux:table>
                                <flux:table.columns>
                                    <flux:table.column>Évaluation</flux:table.column>
                                    <flux:table.column>Type</flux:table.column>
                                    <flux:table.column align="end">Note /20</flux:table.column>
                                    <flux:table.column class="hidden sm:table-cell">Publiée le</flux:table.column>
                                </flux:table.columns>
                                <flux:table.rows>
                                    @foreach ($saisiesMatiere->sortBy(fn ($s) => $s->feuille->publiee_le) as $saisie)
                                        <flux:table.row :key="$saisie->id">
                                            <flux:table.cell variant="strong">{{ $saisie->feuille->libelle }}</flux:table.cell>
                                            <flux:table.cell>
                                                <x-ui.badge-type-note :type="$saisie->feuille->type->value" />
                                                @if ($saisie->feuille->session_controle_id !== null)
                                                    <flux:badge size="sm" color="violet">Contrôle</flux:badge>
                                                @endif
                                            </flux:table.cell>
                                            <flux:table.cell align="end" class="tabular">
                                                @if ($saisie->statut === App\Enums\StatutSaisie::Note)
                                                    <span class="font-semibold">{{ str_replace('.', ',', (string) $saisie->valeur) }}</span>
                                                @else
                                                    <flux:badge size="sm" color="sky">{{ $saisie->statut->libelle() }}</flux:badge>
                                                @endif
                                            </flux:table.cell>
                                            <flux:table.cell class="hidden tabular sm:table-cell">{{ $saisie->feuille->publiee_le?->format('d/m/Y') }}</flux:table.cell>
                                        </flux:table.row>
                                    @endforeach
                                </flux:table.rows>
                            </flux:table>
                        </div>
                    </article>
                @endforeach
            </section>
        @endforeach

        <flux:text class="mt-6 text-xs">« Absent » et « Dispensé » ne sont pas des zéros. Seuls les résultats officiels arrêtés par l'administration sont présentés comme moyennes.</flux:text>
    @endif
</div>
