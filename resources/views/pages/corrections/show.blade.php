<?php

use App\Enums\StatutCorrection;
use App\Http\Requests\DeciderCorrectionRequest;
use App\Models\CorrectionDonnees;
use App\Models\JournalAudit;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use App\Services\CorrectionDonneesService;
use App\Services\JournalAuditService;
use App\Support\ChampsCorrigeables;
use App\Support\ReglesFormulaire;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Fiche d'une correction (D12) : contexte complet, provenance, revue, application et historique. Chaque action
 * revérifie sa Policy ; le statut est revérifié par CorrectionDonneesService sous verrou.
 */
new #[Title('Correction de donnée')] class extends Component {
    #[Locked]
    public int $correctionId;

    #[Locked]
    public ?string $action = null;

    public string $motif_decision = '';

    private const ACTIONS = [
        'soumettre' => ['policy' => 'soumettre', 'vers' => StatutCorrection::EnRevue, 'libelle' => 'Soumettre à la revue'],
        'approuver' => ['policy' => 'decider', 'vers' => StatutCorrection::Approuvee, 'libelle' => 'Approuver'],
        'rejeter' => ['policy' => 'decider', 'vers' => StatutCorrection::Rejetee, 'libelle' => 'Rejeter'],
        'appliquer' => ['policy' => 'appliquer', 'vers' => StatutCorrection::Appliquee, 'libelle' => 'Appliquer'],
        'annuler' => ['policy' => 'annuler', 'vers' => StatutCorrection::Annulee, 'libelle' => 'Annuler la correction'],
    ];

    public function mount(CorrectionDonnees $correction): void
    {
        Gate::authorize('view', $correction);

        $this->correctionId = $correction->id;
    }

    #[Computed]
    public function correction(): CorrectionDonnees
    {
        return CorrectionDonnees::query()
            ->with(['programme.specialite', 'programme.anneeUniversitaire', 'proposant:id,name', 'reviseur:id,name', 'applicateur:id,name'])
            ->findOrFail($this->correctionId);
    }

    #[Computed]
    public function cible(): UniteEnseignement|ProgrammeMatiere|null
    {
        return app(CorrectionDonneesService::class)->cibleDe($this->correction);
    }

    /**
     * @return Collection<int, JournalAudit>
     */
    #[Computed]
    public function historique(): Collection
    {
        return app(JournalAuditService::class)->pour($this->correction, 100)->reverse()->values();
    }

    /**
     * Actions proposées : permises par la Policy et par la carte des transitions.
     *
     * @return list<string>
     */
    public function actionsPossibles(): array
    {
        $correction = $this->correction;

        return array_values(array_filter(array_keys(self::ACTIONS), fn (string $action): bool => $correction->statut->peutPasserA(self::ACTIONS[$action]['vers'])
            && Gate::allows(self::ACTIONS[$action]['policy'], $correction)));
    }

    public function libelleAction(?string $action): string
    {
        return self::ACTIONS[(string) $action]['libelle'] ?? '';
    }

    public function demander(string $action): void
    {
        $definition = self::ACTIONS[$action] ?? abort(404);
        Gate::authorize($definition['policy'], $this->correction);

        $this->resetValidation();
        $this->action = $action;
        $this->motif_decision = '';
        Flux::modal('correction-action')->show();
    }

    public function confirmer(): void
    {
        $definition = self::ACTIONS[(string) $this->action] ?? abort(404);
        $correction = $this->correction;
        Gate::authorize($definition['policy'], $correction);

        $requete = ReglesFormulaire::pour(DeciderCorrectionRequest::class, ['correction' => $correction]);
        $this->validate($requete->rules(), ReglesFormulaire::messages($requete), ['motif_decision' => 'motif']);

        $service = app(CorrectionDonneesService::class);
        $motif = trim($this->motif_decision) === '' ? null : $this->motif_decision;

        try {
            $resultat = match ($this->action) {
                'soumettre' => $service->soumettre($correction),
                'approuver' => $service->approuver($correction, $motif),
                'rejeter' => $service->rejeter($correction, (string) $motif),
                'appliquer' => $service->appliquer($correction),
                default => $service->annuler($correction, $motif),
            };
        } catch (ValidationException $e) {
            $erreurs = $e->errors();

            if (isset($erreurs['motif_decision'])) {
                throw $e;
            }

            Flux::toast(variant: 'danger', heading: 'Action refusée', text: (string) collect($erreurs)->flatten()->first());
            $this->rafraichir();

            return;
        }

        Flux::modal('correction-action')->close();
        $resultat->statut === StatutCorrection::Conflit
            ? Flux::toast(variant: 'warning', heading: 'Conflit', text: 'La valeur visée a changé depuis la proposition : rien n\'a été modifié.')
            : Flux::toast(variant: 'success', text: 'Correction : '.mb_strtolower($resultat->statut->libelle()).'.');
        $this->rafraichir();
    }

    private function rafraichir(): void
    {
        unset($this->correction, $this->cible, $this->historique);
    }
}; ?>

@php
    $correction = $this->correction;
    $cible = $this->cible;
    $affiche = fn (?string $v) => $v ?? 'vide';
    $anomalie = $correction->anomalieAcademique();
    $importees = $cible?->valeurs_importees;
    $actuelle = $cible === null ? null : ChampsCorrigeables::valeur($cible, $correction->champ);
    $libellesJournal = [
        'correction.proposee' => 'Proposée',
        'correction.soumise' => 'Soumise à la revue',
        'correction.approuvee' => 'Approuvée',
        'correction.rejetee' => 'Rejetée',
        'correction.appliquee' => 'Appliquée',
        'correction.annulee' => 'Annulée',
        'correction.conflit' => 'Conflit constaté',
    ];
@endphp

<div>
    <x-ui.page-header
        :title="'Correction n° '.$correction->id"
        :description="$correction->cible_libelle.' — '.ChampsCorrigeables::libelle($correction->champ)"
        :breadcrumbs="[['label' => 'Anomalies et corrections', 'href' => route('corrections.index', ['onglet' => 'corrections'])], ['label' => 'Correction n° '.$correction->id]]"
    >
        <x-slot:actions>
            <flux:badge :color="$correction->statut->couleur()">{{ $correction->statut->libelle() }}</flux:badge>
            @foreach ($this->actionsPossibles() as $possible)
                <flux:button size="sm" :variant="in_array($possible, ['approuver', 'appliquer', 'soumettre'], true) ? 'primary' : ($possible === 'rejeter' ? 'danger' : 'filled')" wire:click="demander('{{ $possible }}')">
                    {{ $this->libelleAction($possible) }}
                </flux:button>
            @endforeach
        </x-slot:actions>
    </x-ui.page-header>

    @if ($correction->statut === StatutCorrection::Conflit)
        <flux:callout class="mb-6" icon="exclamation-triangle" variant="warning">
            <flux:callout.heading>Conflit : correction non appliquée</flux:callout.heading>
            <flux:callout.text>{{ $correction->motif_conflit }}</flux:callout.text>
        </flux:callout>
    @elseif ($correction->statut === StatutCorrection::Approuvee && ! $correction->programme->statut->editableEnBrouillon())
        <flux:callout class="mb-6" icon="lock-closed" variant="warning">
            <flux:callout.text>Le programme est « {{ $correction->programme->statut->libelle() }} » : la correction ne peut être appliquée que sur un brouillon ou un programme à corriger.</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="app-card p-5">
            <flux:heading>Valeurs</flux:heading>
            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-zinc-500 dark:text-zinc-400">Valeur importée (fiche)</dt>
                <dd class="tabular">{{ is_array($importees) ? $affiche($importees[$correction->champ] ?? null) : 'non conservée' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Valeur constatée à la proposition</dt>
                <dd class="tabular">{{ $affiche($correction->valeur_initiale) }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Valeur proposée</dt>
                <dd class="tabular font-semibold">{{ $affiche($correction->valeur_proposee) }}{{ $correction->valeur_proposee === $correction->valeur_initiale ? ' (confirmation)' : '' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Valeur actuelle</dt>
                <dd class="tabular">{{ $cible === null ? 'élément supprimé' : $affiche($actuelle) }}</dd>
            </dl>
        </section>

        <section class="app-card p-5">
            <flux:heading>Contexte et provenance</flux:heading>
            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-zinc-500 dark:text-zinc-400">Programme</dt>
                <dd>
                    <flux:link :href="route('programmes.show', $correction->programme)" wire:navigate>{{ $correction->programme->libelleCourt() }}</flux:link>
                    <x-ui.badge-programme class="ms-1" :statut="$correction->programme->statut" />
                </dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Élément</dt>
                <dd>{{ $correction->cible_libelle }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Anomalie</dt>
                <dd>{{ $anomalie ? $anomalie->libelle().' ('.$anomalie->value.')' : 'Aucune (correction libre)' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Document source</dt>
                <dd>{{ $cible?->source_document ?? '—' }}{{ $cible?->source_section ? ' — '.$cible->source_section : '' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Référence citée</dt>
                <dd>{{ $correction->reference_source ?? '—' }}</dd>
            </dl>
        </section>

        <section class="app-card p-5">
            <flux:heading>Proposition</flux:heading>
            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-zinc-500 dark:text-zinc-400">Proposée par</dt>
                <dd>{{ $correction->proposant?->name ?? 'Compte supprimé' }}, le {{ $correction->created_at?->format('d/m/Y H:i') }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Motif</dt>
                <dd class="whitespace-pre-line">{{ $correction->motif }}</dd>
            </dl>
        </section>

        <section class="app-card p-5">
            <flux:heading>Décision et application</flux:heading>
            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-zinc-500 dark:text-zinc-400">Revue par</dt>
                <dd>{{ $correction->reviseur?->name ?? '—' }}{{ $correction->decide_le ? ', le '.$correction->decide_le->format('d/m/Y H:i') : '' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Motif de décision</dt>
                <dd class="whitespace-pre-line">{{ $correction->motif_decision ?? '—' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">Appliquée par</dt>
                <dd>{{ $correction->applicateur?->name ?? '—' }}{{ $correction->applique_le ? ', le '.$correction->applique_le->format('d/m/Y H:i') : '' }}</dd>
            </dl>
        </section>
    </div>

    <section class="app-card mt-6">
        <div class="p-5 pb-3">
            <flux:heading>Historique</flux:heading>
            <flux:text class="text-sm">Journal d'audit de cette correction (lecture seule, aucune entrée n'est supprimée).</flux:text>
        </div>
        <ol class="space-y-2 border-t border-line px-5 py-4 text-sm">
            @forelse ($this->historique as $entree)
                <li wire:key="hist-{{ $entree->id }}" class="flex flex-wrap gap-x-2">
                    <span class="tabular text-zinc-500 dark:text-zinc-400">{{ $entree->created_at->format('d/m/Y H:i') }}</span>
                    <span class="font-medium">{{ $entree->user?->name ?? 'Système' }}</span>
                    <span>{{ $libellesJournal[$entree->action] ?? $entree->action }}</span>
                    @if (isset($entree->details['avant']) || isset($entree->details['apres']))
                        <span class="tabular">({{ $affiche($entree->details['avant'] ?? null) }} → {{ $affiche($entree->details['apres'] ?? null) }})</span>
                    @endif
                    @if (! empty($entree->details['statut_donnees_verifie']))
                        <span class="text-success">— données de l'élément vérifiées</span>
                    @endif
                    @if (filled($entree->details['motif'] ?? null))
                        <span class="text-zinc-500 dark:text-zinc-400">— {{ $entree->details['motif'] }}</span>
                    @endif
                </li>
            @empty
                <li class="text-zinc-500 dark:text-zinc-400">Aucune action enregistrée.</li>
            @endforelse
        </ol>
    </section>

    <flux:modal name="correction-action" class="w-full md:w-md">
        <form wire:submit="confirmer" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $this->libelleAction($action) }} ?</flux:heading>
                <flux:subheading>
                    @if ($action === 'appliquer')
                        {{ ucfirst(ChampsCorrigeables::libelle($correction->champ)) }} : {{ $affiche($correction->valeur_initiale) }} → {{ $affiche($correction->valeur_proposee) }}.
                        La valeur est revérifiée : si elle a changé depuis la proposition, la correction passe en conflit et rien n'est modifié.
                    @elseif ($action === 'rejeter')
                        Le motif du rejet est obligatoire.
                    @elseif ($action === 'approuver')
                        L'approbation ne modifie encore rien : l'application est une étape distincte.
                    @else
                        L'action sera inscrite dans l'historique de la correction.
                    @endif
                </flux:subheading>
            </div>

            @if ($action !== 'appliquer' && $action !== 'soumettre')
                <flux:textarea wire:model="motif_decision" :label="$action === 'rejeter' ? 'Motif du rejet' : 'Commentaire (facultatif)'" rows="2" :required="$action === 'rejeter'" />
            @endif

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Fermer</flux:button>
                </flux:modal.close>
                <flux:button type="submit" :variant="$action === 'rejeter' ? 'danger' : 'primary'" wire:loading.attr="disabled" wire:target="confirmer">Confirmer</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
