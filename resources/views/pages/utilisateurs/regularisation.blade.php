<?php

use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\User;
use App\Services\ProvisionnementCompteService;
use App\Services\ReconciliationComptesService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Régularisation des comptes existants : bilan (ReconciliationComptesService) et seule action automatique sûre,
 * la création du compte des fiches sans compte dont l'adresse est libre. Les conflits se résolvent sur la fiche ou le
 * compte concernés (liaison explicite, correction d'adresse) : rien n'est fusionné ni lié par e-mail.
 */
new #[Title('Régularisation des comptes')] class extends Component {
    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function rapport(): array
    {
        return app(ReconciliationComptesService::class)->rapport();
    }

    public function provisionnerEtudiant(int $id): void
    {
        $etudiant = Etudiant::query()->findOrFail($id);
        Gate::authorize('gererCompte', $etudiant);
        $this->bilan([app(ProvisionnementCompteService::class)->etudiant($etudiant)]);
    }

    public function provisionnerEnseignant(int $id): void
    {
        $enseignant = Enseignant::query()->where('actif', true)->findOrFail($id);
        Gate::authorize('gererCompte', $enseignant);
        $this->bilan([app(ProvisionnementCompteService::class)->enseignant($enseignant)]);
    }

    /** Toutes les fiches sûres que le compte connecté a le droit de gérer (vérifié fiche par fiche). */
    public function provisionnerTout(): void
    {
        Gate::authorize('viewAny', User::class);
        $service = app(ProvisionnementCompteService::class);
        $resultats = [];

        foreach ($this->rapport['etudiants_a_provisionner'] as $etudiant) {
            if (Gate::allows('gererCompte', $etudiant)) {
                $resultats[] = $service->etudiant($etudiant);
            }
        }

        foreach ($this->rapport['enseignants_a_provisionner'] as $enseignant) {
            if (Gate::allows('gererCompte', $enseignant)) {
                $resultats[] = $service->enseignant($enseignant);
            }
        }

        $this->bilan($resultats);
    }

    /**
     * @param  list<string>  $resultats
     */
    private function bilan(array $resultats): void
    {
        unset($this->rapport);
        $crees = count(array_filter($resultats, fn (string $r) => $r === ProvisionnementCompteService::PROVISIONNE));
        $echecs = $crees === 0 ? 0 : App\Models\InvitationCompte::query()->whereNull('envoyee_le')->whereNotNull('echec_envoi_le')->whereNull('revoquee_le')->whereNull('acceptee_le')->count();
        Flux::toast(variant: $echecs > 0 ? 'warning' : 'success', text: "{$crees} compte(s) créé(s)".($echecs > 0 ? " ; {$echecs} invitation(s) en échec d'envoi (filtre « Envoi échoué »)." : ', invitations envoyées.').(count($resultats) > $crees ? ' Les autres fiches ont changé entre-temps (déjà liées ou adresse prise).' : ''));
    }
}; ?>

<div>
    <x-ui.page-header title="Régularisation des comptes" description="Fiches et comptes créés avant le provisionnement automatique. Seules les fiches sans compte et à l'adresse libre sont traitées automatiquement ; le reste demande une vérification humaine."
        :breadcrumbs="[['label' => 'Utilisateurs', 'href' => route('utilisateurs.index')], ['label' => 'Régularisation']]">
        <x-slot:actions>
            @php($surs = $this->rapport['etudiants_a_provisionner']->count() + $this->rapport['enseignants_a_provisionner']->count())
            @if ($surs > 0 && (auth()->user()->can('create', App\Models\Etudiant::class) || auth()->user()->can('create', App\Models\Enseignant::class)))
                <flux:button variant="primary" icon="user-plus" wire:click="provisionnerTout" wire:confirm="Créer {{ $surs }} compte(s) et envoyer les invitations d'activation ? Seules les fiches que vous gérez sont traitées.">Créer les comptes sûrs ({{ $surs }})</flux:button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @php($r = $this->rapport)
    <div class="space-y-6">
        <section class="app-card" aria-labelledby="a-provisionner">
            <header class="app-toolbar"><flux:heading id="a-provisionner" size="lg" level="2">Fiches sans compte (adresse libre) · {{ $r['etudiants_a_provisionner']->count() + $r['enseignants_a_provisionner']->count() }}</flux:heading></header>
            @if ($r['etudiants_a_provisionner']->isEmpty() && $r['enseignants_a_provisionner']->isEmpty())
                <x-ui.empty-state icon="check-circle" title="Rien à créer" description="Toutes les fiches ont un compte ou un conflit à résoudre." />
            @else
                <ul class="divide-y divide-line">
                    @foreach ($r['etudiants_a_provisionner'] as $e)
                        <li class="flex flex-wrap items-center gap-2 px-5 py-2 text-sm" wire:key="pe-{{ $e->id }}">
                            <flux:badge size="sm">Étudiant</flux:badge>
                            <flux:link :href="route('etudiants.show', $e)" wire:navigate>{{ $e->prenom }} {{ $e->nom }}</flux:link>
                            <span class="me-auto break-all text-zinc-500">{{ $e->email }}</span>
                            @can('gererCompte', $e)
                                <flux:button size="xs" wire:click="provisionnerEtudiant({{ $e->id }})">Créer le compte</flux:button>
                            @endcan
                        </li>
                    @endforeach
                    @foreach ($r['enseignants_a_provisionner'] as $e)
                        <li class="flex flex-wrap items-center gap-2 px-5 py-2 text-sm" wire:key="pn-{{ $e->id }}">
                            <flux:badge size="sm">Enseignant</flux:badge>
                            <flux:link :href="route('enseignants.show', $e)" wire:navigate>{{ $e->prenom }} {{ $e->nom }}</flux:link>
                            <span class="me-auto break-all text-zinc-500">{{ $e->email }}</span>
                            @can('gererCompte', $e)
                                <flux:button size="xs" wire:click="provisionnerEnseignant({{ $e->id }})">Créer le compte</flux:button>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="app-card" aria-labelledby="conflits">
            <header class="app-toolbar">
                <flux:heading id="conflits" size="lg" level="2">Adresse déjà utilisée par un compte · {{ $r['etudiants_conflit']->count() + $r['enseignants_conflit']->count() }}</flux:heading>
                <flux:text class="text-sm">Jamais liés automatiquement. Si le compte est bien celui de la personne, liez-le depuis la fiche (il doit avoir le rôle correspondant) ; sinon corrigez l'une des adresses.</flux:text>
            </header>
            <ul class="divide-y divide-line">
                @foreach ([...$r['etudiants_conflit'], ...$r['enseignants_conflit']] as $c)
                    @php($estEtudiant = $c['fiche'] instanceof App\Models\Etudiant)
                    <li class="flex flex-wrap items-center gap-2 px-5 py-2 text-sm" wire:key="c-{{ $estEtudiant ? 'e' : 'n' }}{{ $c['fiche']->id }}">
                        <flux:badge size="sm">{{ $estEtudiant ? 'Étudiant' : 'Enseignant' }}</flux:badge>
                        <flux:link :href="$estEtudiant ? route('etudiants.show', $c['fiche']) : route('enseignants.show', $c['fiche'])" wire:navigate>{{ $c['fiche']->prenom }} {{ $c['fiche']->nom }}</flux:link>
                        <span class="text-zinc-500">↔ compte</span>
                        <flux:link :href="route('utilisateurs.show', $c['compte'])" wire:navigate>{{ $c['compte']->name }}</flux:link>
                        <span class="break-all text-zinc-500">{{ $c['compte']->email }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="app-card" aria-labelledby="sans-fiche">
            <header class="app-toolbar">
                <flux:heading id="sans-fiche" size="lg" level="2">Comptes étudiant / enseignant sans fiche · {{ $r['comptes_sans_fiche']->count() }}</flux:heading>
                <flux:text class="text-sm">Liez-les à la bonne fiche, retirez le rôle, ou désactivez-les. Aucun rôle n'est retiré automatiquement.</flux:text>
            </header>
            <ul class="divide-y divide-line">
                @foreach ($r['comptes_sans_fiche'] as $u)
                    <li class="flex flex-wrap items-center gap-2 px-5 py-2 text-sm" wire:key="sf-{{ $u->id }}">
                        <flux:link :href="route('utilisateurs.show', $u)" wire:navigate>{{ $u->name }}</flux:link>
                        <span class="break-all text-zinc-500">{{ $u->email }}</span>
                        @foreach ($u->roles() as $role)<x-ui.badge-role :role="$role" />@endforeach
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="app-card" aria-labelledby="anomalies">
            <header class="app-toolbar"><flux:heading id="anomalies" size="lg" level="2">Liaisons à vérifier</flux:heading></header>
            <ul class="divide-y divide-line">
                @foreach ($r['fiches_role_manquant'] as $f)
                    <li class="px-5 py-2 text-sm" wire:key="rm-{{ $f->getTable() }}{{ $f->id }}">
                        <flux:badge size="sm" color="amber">Rôle manquant</flux:badge>
                        {{ $f->prenom }} {{ $f->nom }} est liée au compte <flux:link :href="route('utilisateurs.show', $f->user)" wire:navigate>{{ $f->user->email }}</flux:link>, qui n'a pas le rôle « {{ $f instanceof App\Models\Etudiant ? 'Étudiant' : 'Enseignant' }} » : il n'a aucun accès à son espace.
                    </li>
                @endforeach
                @foreach ($r['fiches_compte_desactive'] as $f)
                    <li class="px-5 py-2 text-sm" wire:key="cd-{{ $f->getTable() }}{{ $f->id }}">
                        <flux:badge size="sm" color="zinc">Compte désactivé</flux:badge>
                        {{ $f->prenom }} {{ $f->nom }} — compte <flux:link :href="route('utilisateurs.show', $f->user)" wire:navigate>{{ $f->user->email }}</flux:link> désactivé (la fiche et son historique sont conservés).
                    </li>
                @endforeach
                @if ($r['fiches_role_manquant']->isEmpty() && $r['fiches_compte_desactive']->isEmpty())
                    <li class="px-5 py-3 text-sm text-zinc-500">Aucune liaison incohérente.</li>
                @endif
            </ul>
        </section>

        <section class="app-card p-5" aria-labelledby="non-actives">
            <flux:heading id="non-actives" size="lg" level="2">Comptes actifs jamais activés · {{ $r['comptes_non_actives']->count() }}</flux:heading>
            <flux:text class="text-sm">Invitation en attente, expirée, en échec ou compte antérieur aux invitations. <flux:link :href="route('utilisateurs.index', ['acces' => 'non_active'])" wire:navigate>Voir la liste filtrée</flux:link>.</flux:text>
        </section>
    </div>
</div>
