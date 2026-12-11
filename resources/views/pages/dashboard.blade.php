<?php

use App\Services\StatistiquesService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tableau de bord')] class extends Component {
    #[Computed]
    public function estAdmin(): bool
    {
        return Gate::allows('voir-statistiques');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function stats(): array
    {
        return app(StatistiquesService::class)->tableauDeBord();
    }

    /**
     * Circuits académiques : visibles par l'administration académique et la scolarité seulement.
     *
     * @return array<string, int>|null
     */
    #[Computed]
    public function flux(): ?array
    {
        return auth()->user()?->aPermission(App\Enums\Permission::NotesValider, App\Enums\Permission::InscriptionsGerer)
            ? app(StatistiquesService::class)->fluxAcademiques() : null;
    }

    /**
     * Espace enseignant : compteurs réels de son périmètre (affectations en cours, ses feuilles).
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function enseignement(): ?array
    {
        $user = auth()->user();

        return $user?->aPermission(App\Enums\Permission::NotesSaisirSiennes) && $user->enseignant !== null
            ? app(App\Services\EspaceEnseignantService::class)->tableauDeBord($user) : null;
    }

    /** Espace étudiant : fiche liée au compte (jamais un paramètre). */
    #[Computed]
    public function etudiant(): ?App\Models\Etudiant
    {
        $user = auth()->user();

        return $user?->aPermission(App\Enums\Permission::DossierVoirSien) ? $user->etudiant()->with('classe.programme.anneeUniversitaire', 'classe.programme.specialite')->first() : null;
    }

    #[Computed]
    public function notesRecentes(): Collection
    {
        return app(StatistiquesService::class)->notesRecentes(6);
    }
}; ?>

<div>
    <x-ui.page-header
        title="Tableau de bord"
        description="Vue d'ensemble de la scolarité : effectifs, programmes et notes saisies."
    />

    @if ($this->enseignement !== null)
        @php
            $e = $this->enseignement;
            $f = $e['feuilles'];
        @endphp
        <section class="mb-6" aria-labelledby="espace-enseignant">
            <flux:heading id="espace-enseignant" size="lg" level="2" class="mb-3">Mon enseignement</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-ui.stat-card label="Matières en cours" :value="$e['matieres']" :hint="$e['programmes'].' programme(s) · '.$e['classes'].' classe(s)'" icon="book-open" :href="route('mes-affectations')" />
                <x-ui.stat-card label="Étudiants concernés" :value="$e['etudiants']" icon="users" :href="route('mes-etudiants')" />
                <x-ui.stat-card label="Brouillons à compléter" :value="$f['brouillon'] ?? 0" :hint="$e['a_corriger'].' renvoyée(s) à corriger'" icon="pencil-square" :href="route('feuilles.index', ['statut' => 'brouillon'])" />
                <x-ui.stat-card label="En revue ou publiées" :value="($f['soumise'] ?? 0) + ($f['en_revue'] ?? 0) + ($f['approuvee'] ?? 0)" :hint="(($f['publiee'] ?? 0) + ($f['verrouillee'] ?? 0)).' publiée(s) ou verrouillée(s)'" icon="eye" :href="route('feuilles.index')" />
            </div>
            @if ($e['a_corriger'] > 0)
                <flux:callout icon="arrow-uturn-left" variant="warning" class="mt-4">
                    <flux:callout.heading>{{ $e['a_corriger'] }} feuille(s) renvoyée(s) par la revue</flux:callout.heading>
                    <flux:callout.text>Corrigez-les puis soumettez-les de nouveau. <flux:link :href="route('feuilles.index', ['statut' => 'a_corriger'])" wire:navigate>Voir les feuilles à corriger</flux:link></flux:callout.text>
                </flux:callout>
            @endif
            @foreach ($e['controles'] as $c)
                <flux:callout icon="arrow-path-rounded-square" variant="secondary" class="mt-4" wire:key="ctrl-{{ $c['session']->id }}-{{ $c['matiere']->id }}">
                    <flux:callout.heading>Contrôle : {{ $c['matiere']->matiere->intitule }} ({{ $c['inscrits'] }} inscrit(s))</flux:callout.heading>
                    <flux:callout.text>
                        {{ $c['session']->libelle }} —
                        {{ $c['feuille'] ? 'feuille '.mb_strtolower($c['feuille']->statut->libelle()).'.' : 'aucune feuille de contrôle créée.' }}
                        <flux:link :href="$c['feuille'] ? route('feuilles.show', $c['feuille']) : route('feuilles.index', ['matiere' => $c['matiere']->id])" wire:navigate>{{ $c['feuille'] ? 'Ouvrir la feuille' : 'Créer la feuille' }}</flux:link>
                    </flux:callout.text>
                </flux:callout>
            @endforeach
        </section>
    @endif

    @if ($this->etudiant !== null)
        @php
            $et = $this->etudiant;
            $espace = app(App\Services\EspaceEtudiantService::class);
            $references = $espace->resultatsDeReference($et);
            $actions = $espace->actionsAttendues($et);
            $decision = $espace->decision($et);
            $dernieres = $espace->dernieresNotes($et);
        @endphp
        <section class="mb-6 space-y-4" aria-labelledby="espace-etudiant">
            <div class="app-card flex flex-wrap items-center gap-4 p-5">
                <div class="me-auto min-w-0">
                    <flux:heading id="espace-etudiant" size="lg" level="2">{{ $et->prenom }} {{ $et->nom }}</flux:heading>
                    <flux:text class="text-sm">
                        Classe {{ $et->classe->code }}
                        @if ($et->classe->programme)
                            · {{ $et->classe->programme->libelleCourt() }} · {{ $et->classe->programme->anneeUniversitaire?->libelle ?? 'année non renseignée' }}
                        @endif
                    </flux:text>
                </div>
                <flux:button size="sm" icon="identification" :href="route('mon-dossier')" wire:navigate>Mon dossier</flux:button>
            </div>

            @if ($actions !== [])
                <flux:callout icon="bell-alert" variant="warning">
                    <flux:callout.heading>Actions attendues</flux:callout.heading>
                    <ul class="mt-1 space-y-1 text-sm">
                        @foreach ($actions as $a)
                            <li><flux:link :href="$a['href']" wire:navigate>{{ $a['libelle'] }}</flux:link> — {{ $a['aide'] }}</li>
                        @endforeach
                    </ul>
                </flux:callout>
            @endif

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="app-card" aria-labelledby="resultats-officiels">
                    <div class="app-toolbar flex items-center">
                        <flux:heading id="resultats-officiels" class="me-auto">Résultats officiels</flux:heading>
                        <flux:link :href="route('mes-notes')" wire:navigate class="text-sm">Détail</flux:link>
                    </div>
                    @if ($references->isEmpty())
                        <x-ui.empty-state icon="document-text" title="Aucun résultat officiel" description="Vos résultats apparaîtront ici lorsque l'administration les aura arrêtés. Vos notes publiées restent consultables dans Mes notes." />
                    @else
                        <ul class="divide-y divide-line">
                            @foreach ($references as $r)
                                @php [$lib, $coul] = App\Support\NoeudResultat::libelle($r->decision); @endphp
                                <li class="flex flex-wrap items-center gap-2 px-5 py-3" wire:key="ref-{{ $r->id }}">
                                    <span class="me-auto text-sm">{{ $r->periode === 'ANNEE' ? 'Année' : $r->periode }} · {{ $r->programme->libelleCourt() }}
                                        @if ($r->session === 'controle')<flux:badge size="sm" color="violet">Après contrôle</flux:badge>@endif
                                    </span>
                                    <span class="tabular font-semibold">{{ $r->detail['arbre']['moyenne'] !== null ? str_replace('.', ',', $r->detail['arbre']['moyenne']) : App\Support\NoeudResultat::libelle($r->statut_calcul)[0] }}</span>
                                    <flux:badge size="sm" :color="$coul">{{ $lib }}</flux:badge>
                                    @if ($r->a_recalculer)
                                        <flux:badge size="sm" color="amber">En cours de révision</flux:badge>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section class="app-card" aria-labelledby="dernieres-notes">
                    <div class="app-toolbar flex items-center">
                        <flux:heading id="dernieres-notes" class="me-auto">Dernières notes publiées</flux:heading>
                        <flux:link :href="route('mes-notes')" wire:navigate class="text-sm">Toutes mes notes</flux:link>
                    </div>
                    @if ($dernieres->isEmpty())
                        <x-ui.empty-state icon="clipboard-document-list" title="Aucune note publiée" description="Vos notes apparaissent ici dès leur publication officielle." />
                    @else
                        <ul class="divide-y divide-line">
                            @foreach ($dernieres as $s)
                                <li class="flex flex-wrap items-center gap-2 px-5 py-3" wire:key="n-{{ $s->id }}">
                                    <span class="me-auto text-sm">{{ $s->feuille->programmeMatiere->matiere->intitule }} · {{ $s->feuille->libelle }}
                                        @if ($s->feuille->session_controle_id !== null)<flux:badge size="sm" color="violet">Contrôle</flux:badge>@endif
                                    </span>
                                    <span class="tabular font-semibold">{{ $s->statut === App\Enums\StatutSaisie::Note ? str_replace('.', ',', (string) $s->valeur) : $s->statut->libelle() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <div class="app-card flex flex-wrap items-center gap-3 p-5">
                <div class="me-auto">
                    <div class="font-medium">Décision de progression</div>
                    <flux:text class="text-sm">
                        @if ($decision)
                            {{ $decision->decision === 'admis' ? 'Admis(e)' : 'Redoublement' }}, confirmée le {{ $decision->created_at?->format('d/m/Y') }} par l'administration.
                        @else
                            Aucune décision confirmée par l'administration pour l'instant.
                        @endif
                    </flux:text>
                </div>
                <flux:button size="sm" icon="map" :href="route('mon-parcours')" wire:navigate>Mon parcours</flux:button>
            </div>
        </section>
    @endif

    @if (! $this->estAdmin)
        @php
            // Raccourcis vers les seuls espaces ouverts au compte (mêmes Policies que la barre latérale).
            $u = auth()->user();
            $espaces = array_filter([
                $u->can('dossier.voir_sien') ? ['libelle' => 'Mon dossier', 'aide' => 'Votre inscription, votre programme et votre historique.', 'icone' => 'identification', 'href' => route('mon-dossier')] : null,
                $u->can('dossier.voir_sien') ? ['libelle' => 'Mes notes', 'aide' => 'Vos notes officielles publiées.', 'icone' => 'clipboard-document-list', 'href' => route('mes-notes')] : null,
                $u->can('notes.saisir_siennes') ? ['libelle' => 'Saisie des notes', 'aide' => 'Vos feuilles de notes : saisie, soumission, retours.', 'icone' => 'pencil-square', 'href' => route('feuilles.index')] : null,
                $u->can('affectations.voir_siennes') ? ['libelle' => 'Mes affectations', 'aide' => 'Les matières qui vous sont confiées.', 'icone' => 'arrows-right-left', 'href' => route('mes-affectations')] : null,
                $u->can('programmes.coordonner') ? ['libelle' => 'Feuilles de notes', 'aide' => 'Suivi et revue des notes de vos programmes.', 'icone' => 'clipboard-document-check', 'href' => route('feuilles.index')] : null,
                $u->can('viewAny', App\Models\Programme::class) ? ['libelle' => 'Programmes', 'aide' => 'Les programmes que vous pouvez consulter.', 'icone' => 'academic-cap', 'href' => route('programmes.index')] : null,
                $u->can('viewAny', App\Models\User::class) ? ['libelle' => 'Utilisateurs', 'aide' => 'Comptes, rôles et sécurité.', 'icone' => 'user-group', 'href' => route('utilisateurs.index')] : null,
            ]);
        @endphp

        @if ($espaces === [])
            <flux:callout icon="information-circle" variant="secondary">
                <flux:callout.heading>Accès restreint</flux:callout.heading>
                <flux:callout.text>
                    La gestion des étudiants, des matières, des notes et des programmes est réservée aux administrateurs.
                    Contactez un administrateur si vous avez besoin d'un accès.
                </flux:callout.text>
            </flux:callout>
        @else
            <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($espaces as $espace)
                    <li>
                        <a href="{{ $espace['href'] }}" wire:navigate class="app-card flex items-start gap-3 p-5 transition hover:border-brand-500 focus-visible:outline-2 focus-visible:outline-brand-600">
                            <div class="rounded-lg bg-brand-50 p-2 text-brand-700 dark:bg-white/5 dark:text-brand-300">
                                <flux:icon :name="$espace['icone']" class="size-5" />
                            </div>
                            <div class="min-w-0">
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $espace['libelle'] }}</div>
                                <flux:text class="mt-0.5 text-sm">{{ $espace['aide'] }}</flux:text>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    @else
        @php
            $stats = $this->stats;
            $maxType = max(1, ...array_values($stats['notes']['par_type']));
            $maxEffectif = max(1, ...array_merge([1], array_column($stats['effectif_par_classe'], 'effectif')));
        @endphp

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <x-ui.stat-card label="Étudiants" :value="$stats['etudiants']" icon="users" :href="route('etudiants.index')" />
            <x-ui.stat-card label="Matières" :value="$stats['matieres']" icon="book-open" :href="route('matieres.index')" />
            <x-ui.stat-card label="Classes" :value="$stats['classes']['total']" :hint="$stats['classes']['actives'].' active(s)'" icon="building-library" />
            <x-ui.stat-card label="Programmes" :value="$stats['programmes']['total']" :hint="$stats['programmes']['valides'].' validé(s)'" icon="academic-cap" :href="route('programmes.index')" />
            <x-ui.stat-card label="Notes saisies" :value="$stats['notes']['total']" icon="clipboard-document-list" :href="route('notes.index')" />
        </div>

        @php
            // Tri décroissant sur le coefficient : PostgreSQL place les valeurs nulles en premier.
            $aTraiter = [
                ['valeur' => $stats['a_traiter']['matieres_sans_coefficient'], 'libelle' => 'Matières sans coefficient', 'aide' => 'Exclues des moyennes générales.', 'icone' => 'book-open', 'href' => route('matieres.index', ['sortBy' => 'coefficient', 'sortDir' => 'desc'])],
                ['valeur' => $stats['a_traiter']['etudiants_sans_note'], 'libelle' => 'Étudiants sans aucune note', 'aide' => 'Aucune moyenne calculable.', 'icone' => 'users', 'href' => route('etudiants.index', ['sans-note' => 1])],
                ['valeur' => $stats['a_traiter']['programmes_brouillon'], 'libelle' => 'Programmes en brouillon', 'aide' => 'Saisie de notes impossible tant qu\'ils ne sont pas validés.', 'icone' => 'academic-cap', 'href' => route('programmes.index', ['statut' => 'brouillon'])],
            ];
        @endphp

        @if ($this->flux !== null)
            <section class="app-card mt-6" aria-labelledby="circuits">
                <div class="px-5 pt-4">
                    <flux:heading id="circuits">Circuits académiques</flux:heading>
                </div>
                <dl class="grid gap-4 p-5 sm:grid-cols-3 xl:grid-cols-6">
                    @foreach ([
                        'regles_soumises' => 'Versions de règles à approuver',
                        'resultats_a_recalculer' => 'Résultats figés à recalculer',
                        'sessions_controle_ouvertes' => 'Sessions de contrôle en cours',
                        'capitalisations_proposees' => 'Capitalisations à décider',
                        'choix_options_en_attente' => 'Choix d\'options à valider',
                        'decisions_progression' => 'Décisions de progression confirmées',
                    ] as $cle => $libelle)
                        <div wire:key="flux-{{ $cle }}">
                            <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ $libelle }}</dt>
                            <dd class="tabular text-2xl font-semibold text-zinc-900 dark:text-white">{{ $this->flux[$cle] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        <section class="app-card mt-6" aria-labelledby="a-traiter">
            <div class="px-5 pt-4">
                <flux:heading id="a-traiter">À traiter</flux:heading>
            </div>
            <ul class="grid divide-y divide-line sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                @foreach ($aTraiter as $point)
                    <li class="flex items-start gap-3 p-5">
                        <div @class(['rounded-lg p-2', 'bg-warning-soft text-warning' => $point['valeur'] > 0, 'bg-zinc-100 text-success dark:bg-white/5' => $point['valeur'] === 0])>
                            <flux:icon :name="$point['valeur'] > 0 ? $point['icone'] : 'check-circle'" class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="tabular text-2xl font-semibold text-zinc-900 dark:text-white">{{ $point['valeur'] }}</div>
                            @if ($point['href'] && $point['valeur'] > 0)
                                <flux:link :href="$point['href']" wire:navigate class="text-sm">{{ $point['libelle'] }}</flux:link>
                            @else
                                <div class="text-sm font-medium text-zinc-700 dark:text-zinc-200">{{ $point['libelle'] }}</div>
                            @endif
                            <flux:text class="mt-0.5 text-xs">{{ $point['valeur'] > 0 ? $point['aide'] : 'Rien à signaler.' }}</flux:text>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="app-card p-5">
                <flux:heading>Notes par type</flux:heading>
                <flux:text class="text-sm">Nombre de notes enregistrées pour chaque type d'évaluation.</flux:text>

                @if ($stats['notes']['total'] === 0)
                    <x-ui.empty-state icon="clipboard-document-list" title="Aucune note" description="Les notes saisies apparaîtront ici.">
                        <flux:button size="sm" variant="primary" :href="route('notes.index')" wire:navigate>Saisir une note</flux:button>
                    </x-ui.empty-state>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($stats['notes']['par_type'] as $type => $total)
                            <li>
                                <div class="mb-1 flex items-center justify-between text-sm">
                                    <x-ui.badge-type-note :type="$type" />
                                    <span class="tabular font-medium">{{ $total }}</span>
                                </div>
                                <div class="h-2 rounded-full bg-zinc-100 dark:bg-zinc-800" role="img" aria-label="{{ $total }} notes de type {{ $type }}">
                                    <div class="h-2 rounded-full bg-brand-600" style="width: {{ round($total / $maxType * 100) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="app-card p-5">
                <flux:heading>Effectif par classe</flux:heading>
                <flux:text class="text-sm">Les classes comptant le plus d'étudiants.</flux:text>

                @if (count($stats['effectif_par_classe']) === 0)
                    <x-ui.empty-state icon="building-library" title="Aucune classe" description="Aucune classe n'est enregistrée." />
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($stats['effectif_par_classe'] as $classe)
                            <li wire:key="classe-{{ $classe['classe_id'] }}">
                                <div class="mb-1 flex items-center justify-between gap-2 text-sm">
                                    <span class="truncate">{{ $classe['code'] }} <span class="text-zinc-500 dark:text-zinc-400">· {{ $classe['nom'] }}</span></span>
                                    <span class="tabular font-medium">{{ $classe['effectif'] }}</span>
                                </div>
                                <div class="h-2 rounded-full bg-zinc-100 dark:bg-zinc-800" role="img" aria-label="{{ $classe['effectif'] }} étudiants en {{ $classe['code'] }}">
                                    <div class="h-2 rounded-full bg-secondary-500" style="width: {{ round($classe['effectif'] / $maxEffectif * 100) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <section class="app-card mt-6">
            <div class="flex items-center justify-between gap-3 p-5 pb-3">
                <div>
                    <flux:heading>Dernières notes saisies</flux:heading>
                    <flux:text class="text-sm">Les six enregistrements les plus récents.</flux:text>
                </div>
                <flux:button size="sm" :href="route('notes.index')" wire:navigate icon-trailing="arrow-right">Toutes les notes</flux:button>
            </div>

            @if ($this->notesRecentes->isEmpty())
                <x-ui.empty-state icon="clipboard-document-list" title="Aucune note récente" />
            @else
                <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Étudiant</flux:table.column>
                            <flux:table.column>Matière</flux:table.column>
                            <flux:table.column>Type</flux:table.column>
                            <flux:table.column align="end">Note</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->notesRecentes as $note)
                                <flux:table.row :key="$note->id">
                                    <flux:table.cell>
                                        <flux:link :href="route('etudiants.show', $note->etudiant_id)" wire:navigate>{{ $note->etudiant->prenom }} {{ $note->etudiant->nom }}</flux:link>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $note->matiere->intitule }}</flux:table.cell>
                                    <flux:table.cell><x-ui.badge-type-note :type="$note->type" /></flux:table.cell>
                                    <flux:table.cell align="end"><x-ui.note-valeur :valeur="$note->valeur" /> <span class="text-zinc-400">/ 20</span></flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            @endif
        </section>

        <flux:callout class="mt-6" icon="information-circle" variant="secondary">
            <flux:callout.heading>Indicateurs volontairement absents</flux:callout.heading>
            <flux:callout.text>
                Les moyennes de classe, classements et exports de résultats ne sont pas proposés : ils dépendent de règles
                académiques non encore confirmées (moyennes d'UE, de semestre et d'année, validation, mentions officielles).
            </flux:callout.text>
        </flux:callout>
    @endif
</div>
