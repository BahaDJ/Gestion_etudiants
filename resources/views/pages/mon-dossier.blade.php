<?php

use App\Models\AffectationEnseignant;
use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\Programme;
use App\Services\AffectationEnseignantService;
use App\Services\ProgrammeService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Espace étudiant : dossier de la fiche liée au compte connecté, en lecture seule. L'étudiant est toujours
 * déduit du compte, jamais d'un paramètre : aucune autre fiche n'est accessible. Le programme n'est affiché
 * que s'il est validé (un brouillon n'est pas un cursus officiel). Les notes n'y figurent pas : aucune
 * publication officielle des résultats n'existe encore.
 */
new #[Title('Mon dossier')] class extends Component {
    #[Computed]
    public function etudiant(): ?Etudiant
    {
        return auth()->user()?->etudiant()->with(['classe', 'inscriptions.anneeUniversitaire', 'inscriptions.classe', 'inscriptions.programme.specialite'])->first();
    }

    #[Computed]
    public function inscription(): ?Inscription
    {
        return $this->etudiant?->inscriptions->firstWhere('statut', App\Enums\StatutInscription::Active);
    }

    #[Computed]
    public function programme(): ?Programme
    {
        $programme = $this->inscription?->programme ?? $this->inscription?->classe->programme;

        return $programme !== null && $programme->estValide() ? app(ProgrammeService::class)->charger($programme) : null;
    }

    /**
     * @return Collection<int, AffectationEnseignant>
     */
    #[Computed]
    public function enseignants(): Collection
    {
        $ids = $this->programme?->unites->flatMap(fn ($unite) => $unite->matieres->pluck('id'))->all() ?? [];

        return app(AffectationEnseignantService::class)->enVigueurPourMatieres($ids);
    }
}; ?>

<div>
    @php
        $etudiant = $this->etudiant;
    @endphp

    <x-ui.page-header
        title="Mon dossier"
        :description="$etudiant ? 'Bienvenue, '.$etudiant->prenom.' '.$etudiant->nom.'.' : 'Votre dossier étudiant.'"
    />

    @if ($etudiant === null)
        <flux:callout icon="information-circle" variant="secondary">
            <flux:callout.heading>Aucune fiche étudiant liée</flux:callout.heading>
            <flux:callout.text>
                Votre compte n'est lié à aucune fiche étudiant. Contactez la scolarité pour qu'un administrateur lie votre compte à votre fiche.
            </flux:callout.text>
        </flux:callout>
    @else
        @php
            $inscription = $this->inscription;
            $programme = $this->programme;
            $programmeInscrit = $inscription?->programme ?? $inscription?->classe->programme;
        @endphp

        <div class="grid gap-6 lg:grid-cols-3">
            <section class="app-card p-5" aria-labelledby="identite">
                <flux:heading id="identite">Identité</flux:heading>
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-zinc-500 dark:text-zinc-400">N° de dossier</dt><dd class="tabular font-medium">{{ $etudiant->id }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">Nom</dt><dd class="font-medium">{{ $etudiant->prenom }} {{ $etudiant->nom }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">E-mail de la fiche</dt><dd class="break-all">{{ $etudiant->email }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">Classe</dt><dd>{{ $etudiant->classe->code }} · {{ $etudiant->classe->nom }}</dd></div>
                </dl>
                <flux:text class="mt-3 text-xs">Une erreur ? Signalez-la à la scolarité : vous ne pouvez pas modifier votre fiche vous-même.</flux:text>
            </section>

            <section class="app-card p-5 lg:col-span-2" aria-labelledby="inscription">
                <flux:heading id="inscription">Inscription en cours</flux:heading>
                @if ($inscription === null)
                    <flux:text class="mt-3 text-sm">Aucune inscription active pour le moment.</flux:text>
                @else
                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
                        <div><dt class="text-zinc-500 dark:text-zinc-400">Année universitaire</dt><dd class="font-medium">{{ $inscription->anneeUniversitaire->libelle }}</dd></div>
                        <div><dt class="text-zinc-500 dark:text-zinc-400">Classe</dt><dd class="font-medium">{{ $inscription->classe->code }}</dd></div>
                        <div><dt class="text-zinc-500 dark:text-zinc-400">Programme</dt><dd class="font-medium">{{ $programmeInscrit?->libelleCourt() ?? 'Non rattaché' }}</dd></div>
                    </dl>
                    @if ($programme)
                        @php
                            $nombreMatieres = $programme->unites->sum(fn ($u) => $u->matieres->count());
                            $credits = $programme->unites->sum(fn ($u) => (int) $u->credits);
                        @endphp
                        <div class="mt-4 grid gap-4 sm:grid-cols-3">
                            <x-ui.stat-card label="Unités d'enseignement" :value="$programme->unites->count()" icon="academic-cap" />
                            <x-ui.stat-card label="Matières" :value="$nombreMatieres" icon="book-open" />
                            <x-ui.stat-card label="Crédits du programme" :value="$credits" icon="check-badge" />
                        </div>
                    @endif
                @endif
            </section>
        </div>

        <section class="mt-6" aria-labelledby="programme">
            <flux:heading id="programme" size="lg" level="2">Mon programme</flux:heading>
            @if ($programme === null)
                @php
                    $motif = $programmeInscrit
                        ? 'Votre programme est en cours de validation : il sera affiché dès sa validation.'
                        : 'Aucun programme validé n\'est rattaché à votre inscription.';
                @endphp
                <div class="app-card mt-3">
                    <x-ui.empty-state icon="academic-cap" title="Programme non disponible" :description="$motif" />
                </div>
            @else
                @foreach ($programme->unites->groupBy('semestre') as $semestre => $unites)
                    <div class="mt-4" wire:key="semestre-{{ $semestre }}">
                        <flux:heading level="3">Semestre {{ $semestre }}</flux:heading>
                        <div class="mt-2 space-y-4">
                            @foreach ($unites as $unite)
                                <article class="app-card" wire:key="unite-{{ $unite->id }}">
                                    <header class="app-toolbar flex flex-wrap items-center gap-2">
                                        <flux:heading class="me-auto">{{ $unite->code }} · {{ $unite->intitule }}</flux:heading>
                                        <flux:badge size="sm" color="zinc">Crédits : {{ $unite->credits ?? '—' }}</flux:badge>
                                        <flux:badge size="sm" color="zinc">Coef. {{ $unite->coefficient === null ? '—' : number_format((float) $unite->coefficient, 2, ',', ' ') }}</flux:badge>
                                        <flux:badge size="sm" :color="$unite->optionnelle ? 'indigo' : 'zinc'">{{ $unite->optionnelle ? 'Optionnelle' : 'Obligatoire' }}</flux:badge>
                                    </header>
                                    @if ($unite->matieres->isNotEmpty())
                                        <div class="overflow-x-auto">
                                            <flux:table>
                                                <flux:table.columns>
                                                    <flux:table.column>Matière</flux:table.column>
                                                    <flux:table.column class="hidden md:table-cell">Code</flux:table.column>
                                                    <flux:table.column align="end">Cr.</flux:table.column>
                                                    <flux:table.column align="end">Coef.</flux:table.column>
                                                    <flux:table.column class="hidden sm:table-cell">Enseignant</flux:table.column>
                                                </flux:table.columns>
                                                <flux:table.rows>
                                                    @foreach ($unite->matieres as $ecue)
                                                        @php
                                                            $affectation = $this->enseignants->get($ecue->id);
                                                        @endphp
                                                        <flux:table.row :key="$ecue->id">
                                                            <flux:table.cell variant="strong">{{ $ecue->matiere->intitule }}</flux:table.cell>
                                                            <flux:table.cell class="hidden md:table-cell">{{ $ecue->code_ecue ?? '—' }}</flux:table.cell>
                                                            <flux:table.cell align="end" class="tabular">{{ $ecue->credits ?? '—' }}</flux:table.cell>
                                                            <flux:table.cell align="end" class="tabular">{{ $ecue->coefficient === null ? '—' : number_format((float) $ecue->coefficient, 2, ',', ' ') }}</flux:table.cell>
                                                            <flux:table.cell class="hidden sm:table-cell">{{ $affectation ? $affectation->enseignant->prenom.' '.$affectation->enseignant->nom : '—' }}</flux:table.cell>
                                                        </flux:table.row>
                                                    @endforeach
                                                </flux:table.rows>
                                            </flux:table>
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            @endif
        </section>

        <section class="app-card mt-6" aria-labelledby="historique">
            <div class="p-5 pb-3"><flux:heading id="historique">Historique d'inscription</flux:heading></div>
            @if ($etudiant->inscriptions->isEmpty())
                <x-ui.empty-state icon="clock" title="Aucune inscription" description="Votre historique d'inscription apparaîtra ici." />
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Année</flux:table.column>
                            <flux:table.column>Classe</flux:table.column>
                            <flux:table.column class="hidden md:table-cell">Période</flux:table.column>
                            <flux:table.column>Statut</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($etudiant->inscriptions as $passee)
                                <flux:table.row :key="$passee->id">
                                    <flux:table.cell>{{ $passee->anneeUniversitaire->libelle }}</flux:table.cell>
                                    <flux:table.cell>{{ $passee->classe->code }}</flux:table.cell>
                                    <flux:table.cell class="hidden tabular md:table-cell">{{ $passee->date_debut->format('d/m/Y') }} → {{ $passee->date_fin?->format('d/m/Y') ?? '…' }}</flux:table.cell>
                                    <flux:table.cell><flux:badge size="sm" :color="$passee->statut === App\Enums\StatutInscription::Active ? 'green' : 'zinc'">{{ $passee->statut->libelle() }}</flux:badge></flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            @endif
        </section>
    @endif
</div>
