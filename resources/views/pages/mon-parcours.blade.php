<?php

use App\Enums\StatutCapitalisation;
use App\Enums\StatutChoixOption;
use App\Enums\StatutSessionControle;
use App\Models\ChoixOption;
use App\Models\DecisionProgression;
use App\Models\Etudiant;
use App\Models\GroupeOption;
use App\Models\InscriptionControle;
use App\Models\ProgrammeMatiere;
use App\Models\SessionControle;
use App\Models\UeCapitalisee;
use App\Services\EligibiliteControleService;
use App\Services\OptionService;
use App\Models\ResultatAcademique;
use App\Services\ProgressionService;
use App\Services\ResultatsAcademiquesService;
use App\Services\SessionControleService;
use App\Support\NoeudResultat;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Espace étudiant « Mon parcours » : uniquement des informations officielles de SA fiche (déduite du compte, jamais
 * d'un paramètre) : crédits issus des résultats figés, décision de progression confirmée, capitalisations
 * approuvées ; sessions de contrôle (éligibilité, inscription, annulation pendant la période) et choix d'options.
 */
new #[Title('Mon parcours')] class extends Component {
    #[Computed]
    public function etudiant(): ?Etudiant
    {
        return auth()->user()?->etudiant()->with('classe.programme')->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function credits(): ?array
    {
        $programme = $this->etudiant?->classe?->programme;

        return $programme ? app(ProgressionService::class)->credits($this->etudiant, $programme) : null;
    }

    #[Computed]
    public function decision(): ?DecisionProgression
    {
        $programmeId = $this->etudiant?->classe?->programme_id;

        return $programmeId ? DecisionProgression::query()->where('etudiant_id', $this->etudiant->id)->where('programme_id', $programmeId)->where('actif', true)->first() : null;
    }

    /**
     * Situation de progression tant qu'aucune décision n'est confirmée : seuls les états non conclusifs sont détaillés ;
     * une évaluation conclusive n'est jamais présentée comme une décision (elle attend la confirmation administrative).
     *
     * @return array{statut: string, raisons: list<string>}|null
     */
    #[Computed]
    public function situation(): ?array
    {
        $programme = $this->etudiant?->classe?->programme;

        if ($programme === null || $this->decision !== null) {
            return null;
        }

        $evaluation = app(ProgressionService::class)->evaluer($this->etudiant, $programme);

        return in_array($evaluation['statut'], [ProgressionService::ADMIS, ProgressionService::REDOUBLEMENT], true)
            ? ['statut' => 'a_confirmer', 'raisons' => []]
            : ['statut' => $evaluation['statut'], 'raisons' => $evaluation['raisons']];
    }

    /**
     * Historique : résultats officiels figés de tous ses programmes (session principale et contrôle), avec la décision
     * confirmée de chaque programme.
     *
     * @return Collection<int, array{programme: App\Models\Programme, resultats: Collection<int, ResultatAcademique>, decision: DecisionProgression|null}>
     */
    #[Computed]
    public function historique(): Collection
    {
        if ($this->etudiant === null) {
            return collect();
        }

        $decisions = DecisionProgression::query()->where('etudiant_id', $this->etudiant->id)->where('actif', true)->get()->keyBy('programme_id');

        return app(ResultatsAcademiquesService::class)->officielsPour($this->etudiant)->groupBy('programme_id')
            ->map(fn (Collection $resultats) => [
                'programme' => $resultats->first()->programme,
                'resultats' => $resultats->sortBy(fn (ResultatAcademique $r) => [$r->periode === 'ANNEE' ? 'Z' : $r->periode, $r->session === 'controle' ? 1 : 0])->values(),
                'decision' => $decisions->get($resultats->first()->programme_id),
            ])->sortByDesc(fn (array $h) => $h['programme']->anneeUniversitaire?->libelle)->values()->toBase();
    }

    /**
     * @return Collection<int, UeCapitalisee>
     */
    #[Computed]
    public function capitalisations(): Collection
    {
        return $this->etudiant ? UeCapitalisee::query()->with('ueReconnue:id,code')->where('etudiant_id', $this->etudiant->id)
            ->where('statut', StatutCapitalisation::Approuvee->value)->get() : collect();
    }

    /**
     * Sessions de contrôle ouvertes aux inscriptions ou en cours, avec l'éligibilité de l'étudiant.
     *
     * @return list<array{session: SessionControle, eligibilite: array<string, mixed>, inscriptions: Collection<int, InscriptionControle>}>
     */
    #[Computed]
    public function controles(): array
    {
        $programmeId = $this->etudiant?->classe?->programme_id;

        if ($programmeId === null) {
            return [];
        }

        return SessionControle::query()->where('programme_id', $programmeId)
            ->whereIn('statut', [StatutSessionControle::Inscriptions->value, StatutSessionControle::Examens->value])->orderBy('semestre')->get()
            ->map(fn (SessionControle $s) => [
                'session' => $s,
                'eligibilite' => app(EligibiliteControleService::class)->evaluer($s, $this->etudiant),
                'inscriptions' => InscriptionControle::query()->where('session_controle_id', $s->id)->where('etudiant_id', $this->etudiant->id)->where('statut', InscriptionControle::INSCRITE)->get(),
            ])->all();
    }

    /**
     * @return Collection<int, GroupeOption>
     */
    #[Computed]
    public function groupes(): Collection
    {
        $programmeId = $this->etudiant?->classe?->programme_id;

        return $programmeId === null ? collect() : GroupeOption::query()->with(['unites:id,code,intitule', 'choix' => fn ($q) => $q->where('etudiant_id', $this->etudiant->id)->with('unite:id,code')->orderBy('id')])
            ->where('programme_id', $programmeId)->where('statut', '!=', 'brouillon')->orderBy('semestre')->get();
    }

    public function inscrire(int $sessionId, int $pmId): void
    {
        $session = SessionControle::query()->findOrFail($sessionId);
        Gate::authorize('sInscrire', $session);
        $pm = ProgrammeMatiere::query()->whereHas('unite', fn ($q) => $q->where('programme_id', $session->programme_id))->findOrFail($pmId);
        app(SessionControleService::class)->inscrire($session, $this->etudiant ?? abort(403), $pm, false);
        unset($this->controles);
        Flux::toast(variant: 'success', text: 'Inscription à l\'épreuve de contrôle enregistrée.');
    }

    public function annulerInscription(int $id): void
    {
        $inscription = InscriptionControle::query()->findOrFail($id);
        Gate::authorize('annulerSienne', $inscription);
        app(SessionControleService::class)->annuler($inscription, false);
        unset($this->controles);
        Flux::toast(variant: 'success', text: 'Inscription annulée.');
    }

    public function choisir(int $groupeId, int $uniteId): void
    {
        $groupe = GroupeOption::query()->with('unites:id')->findOrFail($groupeId);
        Gate::authorize('choisir', [ChoixOption::class, $groupe]);
        app(OptionService::class)->choisir($groupe, $this->etudiant ?? abort(403), $groupe->unites->firstWhere('id', $uniteId) ?? abort(404));
        unset($this->groupes);
        Flux::toast(variant: 'success', text: 'Choix enregistré : il sera validé par la scolarité.');
    }

    public function retirer(int $id): void
    {
        $choix = ChoixOption::query()->findOrFail($id);
        Gate::authorize('retirer', $choix);
        app(OptionService::class)->retirer($choix);
        unset($this->groupes);
        Flux::toast(variant: 'success', text: 'Choix retiré.');
    }
}; ?>

<div>
    <x-ui.page-header title="Mon parcours" description="Crédits, sessions de contrôle, options et progression : uniquement les informations officielles de votre dossier." />

    @if ($this->etudiant === null || $this->credits === null)
        <section class="app-card"><x-ui.empty-state icon="user" title="Aucun parcours" description="Votre compte n'est lié à aucune fiche étudiante rattachée à un programme." /></section>
    @else
        @php
            $t = $this->credits['totaux'];
            $statutsCredits = ['acquis' => ['Acquis', 'green'], 'acquis_par_compensation' => ['Acquis par compensation', 'teal'], 'capitalise' => ['Capitalisé', 'sky'], 'non_acquis' => ['Non acquis', 'red'], 'indetermine' => ['Indéterminé', 'zinc']];
            $situations = ['indetermine' => 'Non déterminée', 'controle_en_attente' => 'En attente du contrôle', 'decision_en_attente' => 'En attente d\'une décision', 'a_confirmer' => 'En attente de confirmation'];
        @endphp
        <section class="mb-6 grid gap-4 sm:grid-cols-3" aria-label="Crédits">
            <x-ui.stat-card label="Crédits obtenus" :value="$t['acquis'] + $t['capitalises']" :hint="$t['capitalises'] > 0 ? 'dont '.$t['capitalises'].' capitalisé(s)' : null" icon="check-badge" />
            <x-ui.stat-card label="Crédits tentés" :value="$t['tentes']" :hint="$t['indetermines'] > 0 ? $t['indetermines'].' UE au statut indéterminé' : null" icon="academic-cap" />
            <x-ui.stat-card label="Décision de progression" :value="$this->decision ? ($this->decision->decision === 'admis' ? 'Admis(e)' : 'Redoublement') : $situations[$this->situation['statut'] ?? 'indetermine']" :hint="$this->decision ? 'Confirmée le '.$this->decision->created_at?->format('d/m/Y') : 'Aucune décision confirmée'" icon="flag" />
        </section>

        @if ($this->credits['a_recalculer'] !== [] || $this->credits['semestres_manquants'] !== [] || ($this->situation && $this->situation['raisons'] !== []))
            <flux:callout icon="information-circle" variant="secondary" class="mb-6">
                <flux:callout.heading>Pourquoi certaines informations ne sont pas encore définitives</flux:callout.heading>
                <ul class="mt-1 list-disc space-y-1 ps-5 text-sm">
                    @if ($this->credits['a_recalculer'] !== [])
                        <li>Résultats en cours de révision ({{ implode(', ', $this->credits['a_recalculer']) }}) : une donnée a changé depuis leur arrêt ; les crédits correspondants ne sont pas définitifs tant que l'administration ne les a pas recalculés.</li>
                    @endif
                    @if ($this->credits['semestres_manquants'] !== [])
                        <li>Aucun résultat officiel arrêté pour : {{ implode(', ', array_map(fn ($s) => 'S'.$s, $this->credits['semestres_manquants'])) }}.</li>
                    @endif
                    @foreach ($this->situation['raisons'] ?? [] as $raison)
                        <li>{{ $raison }}</li>
                    @endforeach
                </ul>
            </flux:callout>
        @elseif ($this->situation && $this->situation['statut'] === 'a_confirmer')
            <flux:callout icon="clock" variant="secondary" class="mb-6">
                <flux:callout.text>Vos résultats sont complets : la décision de progression doit maintenant être confirmée par l'administration.</flux:callout.text>
            </flux:callout>
        @endif

        @if ($this->credits['lignes'] !== [])
            <section class="app-card mb-6" aria-labelledby="credits-titre">
                <header class="app-toolbar"><flux:heading id="credits-titre" size="lg" level="2">Crédits par UE · année en cours</flux:heading></header>
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>UE</flux:table.column>
                            <flux:table.column align="end">Crédits</flux:table.column>
                            <flux:table.column>Statut</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">Explication</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->credits['lignes'] as $l)
                                <flux:table.row :key="'l'.$loop->index">
                                    <flux:table.cell>S{{ $l['semestre'] }} · {{ $l['code'] }} — {{ $l['intitule'] }}
                                        @if ($l['optionnelle'])<flux:badge size="sm" color="zinc">Option</flux:badge>@endif
                                    </flux:table.cell>
                                    <flux:table.cell align="end" class="tabular">{{ $l['credits'] ?? '—' }}</flux:table.cell>
                                    <flux:table.cell><flux:badge size="sm" :color="$statutsCredits[$l['statut']][1]">{{ $statutsCredits[$l['statut']][0] }}</flux:badge></flux:table.cell>
                                    <flux:table.cell class="hidden md:table-cell"><flux:text class="text-sm">{{ $l['raison'] }}</flux:text></flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            </section>
        @endif

        @if ($this->historique->isNotEmpty())
            <section class="app-card mb-6 p-4" aria-labelledby="historique-titre">
                <flux:heading id="historique-titre" size="lg" level="2">Historique des résultats officiels</flux:heading>
                <ol class="mt-3 space-y-4 border-s border-line ps-4">
                    @foreach ($this->historique as $h)
                        <li wire:key="h{{ $h['programme']->id }}">
                            <div class="font-medium">{{ $h['programme']->anneeUniversitaire?->libelle ?? '—' }} · {{ $h['programme']->libelleCourt() }}</div>
                            <ul class="mt-1 space-y-1 text-sm">
                                @foreach ($h['resultats'] as $r)
                                    @php [$lib, $coul] = NoeudResultat::libelle($r->decision); @endphp
                                    <li class="flex flex-wrap items-center gap-2" wire:key="hr{{ $r->id }}">
                                        <span class="w-14">{{ $r->periode === 'ANNEE' ? 'Année' : $r->periode }}</span>
                                        @if ($r->session === 'controle')
                                            <flux:badge size="sm" color="violet">Après contrôle</flux:badge>
                                        @endif
                                        <span class="tabular font-semibold">{{ $r->detail['arbre']['moyenne'] !== null ? str_replace('.', ',', $r->detail['arbre']['moyenne']) : NoeudResultat::libelle($r->statut_calcul)[0] }}</span>
                                        <flux:badge size="sm" :color="$coul">{{ $lib }}</flux:badge>
                                        @if ($r->a_recalculer)
                                            <flux:badge size="sm" color="amber">En cours de révision</flux:badge>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            <flux:text class="mt-1 text-xs">
                                {{ $h['decision'] ? 'Décision confirmée : '.($h['decision']->decision === 'admis' ? 'admis(e)' : 'redoublement').'.' : 'Aucune décision de progression confirmée.' }}
                            </flux:text>
                        </li>
                    @endforeach
                </ol>
                <flux:text class="mt-3 text-xs">La session principale reste affichée après un contrôle : elle n'est jamais remplacée. Le détail des moyennes est dans <flux:link :href="route('mes-notes')" wire:navigate>Mes notes</flux:link>.</flux:text>
            </section>
        @endif

        @if ($this->capitalisations->isNotEmpty())
            <section class="app-card mb-6 p-4" aria-labelledby="cap-titre">
                <flux:heading id="cap-titre" size="lg" level="2">UE capitalisées</flux:heading>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($this->capitalisations as $c)
                        <li wire:key="c{{ $c->id }}">{{ $c->code_ue }} ({{ str_replace('.', ',', rtrim(rtrim((string) $c->moyenne, '0'), '.')) }}) reconnue pour {{ $c->ueReconnue->code }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div id="controle" class="scroll-mt-20"></div>
        @if ($this->controles === [])
            <flux:text class="mb-6 text-sm">Aucune session de contrôle ouverte pour votre programme.</flux:text>
        @endif
        @foreach ($this->controles as $c)
            @php $session = $c['session']; @endphp
            <section class="app-card mb-6 p-4" wire:key="s{{ $session->id }}" aria-labelledby="s{{ $session->id }}-titre">
                <flux:heading id="s{{ $session->id }}-titre" size="lg" level="2">Contrôle S{{ $session->semestre }} · {{ $session->libelle }}</flux:heading>
                <flux:text class="text-sm">Inscriptions du {{ $session->inscriptions_debut->format('d/m/Y') }} au {{ $session->inscriptions_fin->format('d/m/Y') }}. {{ $c['eligibilite']['raison'] }}</flux:text>
                <ul class="mt-2 space-y-1">
                    @foreach ($c['eligibilite']['matieres'] as $m)
                        @php $inscrite = $c['inscriptions']->firstWhere('programme_matiere_id', $m['programme_matiere_id']); @endphp
                        <li class="flex flex-wrap items-center gap-2 text-sm" wire:key="m{{ $session->id }}-{{ $m['programme_matiere_id'] }}">
                            <span class="font-medium">{{ $m['code'] }} — {{ $m['libelle'] }}</span>
                            @if ($inscrite)
                                <flux:badge size="sm" color="sky">Inscrit(e)</flux:badge>
                                @if ($session->periodeInscriptionOuverte())
                                    <flux:button size="xs" variant="ghost" wire:click="annulerInscription({{ $inscrite->id }})" wire:confirm="Annuler votre inscription à cette épreuve ?">Annuler</flux:button>
                                @endif
                            @elseif ($m['statut'] === 'eligible' && $session->periodeInscriptionOuverte())
                                <flux:button size="xs" variant="primary" wire:click="inscrire({{ $session->id }}, {{ $m['programme_matiere_id'] }})">S'inscrire</flux:button>
                            @else
                                <flux:text class="text-xs">{{ $m['raison'] }}</flux:text>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        <div id="options" class="scroll-mt-20"></div>
        @foreach ($this->groupes as $groupe)
            @php $actifs = $groupe->choix->filter(fn ($c) => in_array($c->statut->value, App\Enums\StatutChoixOption::actifs(), true)); @endphp
            <section class="app-card mb-6 p-4" wire:key="g{{ $groupe->id }}" aria-labelledby="g{{ $groupe->id }}-titre">
                <flux:heading id="g{{ $groupe->id }}-titre" size="lg" level="2">Options S{{ $groupe->semestre }} · {{ $groupe->libelle }}</flux:heading>
                <flux:text class="text-sm">{{ $groupe->nombre_choix }} choix à faire{{ $groupe->choix_fin ? ', jusqu\'au '.$groupe->choix_fin->format('d/m/Y H:i') : '' }}. {{ $groupe->periodeOuverte() ? 'Période ouverte.' : 'Période fermée.' }}</flux:text>
                <ul class="mt-2 space-y-1">
                    @foreach ($groupe->unites as $u)
                        @php $choix = $actifs->firstWhere('unite_enseignement_id', $u->id); @endphp
                        <li class="flex flex-wrap items-center gap-2 text-sm" wire:key="u{{ $groupe->id }}-{{ $u->id }}">
                            <span class="font-medium">{{ $u->code }} — {{ $u->intitule }}</span>
                            @if ($choix)
                                <flux:badge size="sm" :color="$choix->statut->couleur()">{{ $choix->statut->libelle() }}</flux:badge>
                                @if ($choix->statut === App\Enums\StatutChoixOption::Soumis && $groupe->periodeOuverte())
                                    <flux:button size="xs" variant="ghost" wire:click="retirer({{ $choix->id }})" wire:confirm="Retirer ce choix ?">Retirer</flux:button>
                                @endif
                            @elseif ($groupe->periodeOuverte() && $actifs->count() < $groupe->nombre_choix)
                                <flux:button size="xs" variant="primary" wire:click="choisir({{ $groupe->id }}, {{ $u->id }})">Choisir</flux:button>
                            @endif
                        </li>
                    @endforeach
                    @foreach ($groupe->choix->where('statut', App\Enums\StatutChoixOption::Rejete) as $rejete)
                        <li class="text-xs text-zinc-500" wire:key="r{{ $rejete->id }}">Choix {{ $rejete->unite->code }} rejeté : {{ $rejete->motif_decision }}</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
</div>
