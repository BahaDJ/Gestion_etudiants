<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas">
        {{-- « dark » : la barre latérale de marque est sombre dans les deux thèmes (voir .app-sidebar). --}}
        <flux:sidebar sticky collapsible="mobile" class="app-sidebar dark">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group heading="Pilotage" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        Tableau de bord
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @canany(['affectations.voir_siennes', 'dossier.voir_sien', 'notes.saisir_siennes'])
                    <flux:sidebar.group heading="Mon espace" class="grid">
                        @can('dossier.voir_sien')
                            <flux:sidebar.item icon="identification" :href="route('mon-dossier')" :current="request()->routeIs('mon-dossier')" wire:navigate>
                                Mon dossier
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('mes-notes')" :current="request()->routeIs('mes-notes')" wire:navigate>
                                Mes notes
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="map" :href="route('mon-parcours')" :current="request()->routeIs('mon-parcours')" wire:navigate>
                                Mon parcours
                            </flux:sidebar.item>
                        @endcan
                        @can('affectations.voir_siennes')
                            <flux:sidebar.item icon="arrows-right-left" :href="route('mes-affectations')" :current="request()->routeIs('mes-affectations')" wire:navigate>
                                Mes affectations
                            </flux:sidebar.item>
                        @endcan
                        @if (auth()->user()->can('notes.saisir_siennes') && ! auth()->user()->canAny(['notes.voir', 'programmes.coordonner']))
                            <flux:sidebar.item icon="pencil-square" :href="route('feuilles.index')" :current="request()->routeIs('feuilles.*')" wire:navigate>
                                Saisie des notes
                            </flux:sidebar.item>
                        @endif
                        @can('notes.saisir_siennes')
                            <flux:sidebar.item icon="users" :href="route('mes-etudiants')" :current="request()->routeIs('mes-etudiants')" wire:navigate>
                                Mes étudiants
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcanany

                {{-- Visibilité seulement : chaque page et chaque action revérifient leur Policy côté serveur. --}}
                @php($u = auth()->user())
                @if ($u->can('viewAny', App\Models\Etudiant::class) || $u->can('viewAny', App\Models\Matiere::class) || $u->can('viewAny', App\Models\Note::class))
                    <flux:sidebar.group heading="Gestion" class="grid">
                        @can('viewAny', App\Models\Etudiant::class)
                            <flux:sidebar.item icon="users" :href="route('etudiants.index')" :current="request()->routeIs('etudiants.*')" wire:navigate>
                                Étudiants
                            </flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Models\Matiere::class)
                            <flux:sidebar.item icon="book-open" :href="route('matieres.index')" :current="request()->routeIs('matieres.*')" wire:navigate>
                                Matières
                            </flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Models\Note::class)
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('notes.index')" :current="request()->routeIs('notes.*')" wire:navigate>
                                Notes
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif

                @if ($u->can('viewAny', App\Models\Programme::class) || $u->can('viewAny', App\Models\Classe::class) || $u->can('viewAny', App\Models\Enseignant::class))
                    <flux:sidebar.group heading="Académique" class="grid">
                        @can('viewAny', App\Models\Programme::class)
                            <flux:sidebar.item icon="academic-cap" :href="route('programmes.index')" :current="request()->routeIs('programmes.*')" wire:navigate>
                                Programmes
                            </flux:sidebar.item>
                        @endcan
                        @canany(['notes.voir', 'programmes.coordonner'])
                            <flux:sidebar.item icon="clipboard-document-check" :href="route('feuilles.index')" :current="request()->routeIs('feuilles.*')" wire:navigate>
                                Feuilles de notes
                            </flux:sidebar.item>
                        @endcanany
                        @can('viewAny', App\Models\CorrectionDonnees::class)
                            <flux:sidebar.item icon="clipboard-document-check" :href="route('corrections.index')" :current="request()->routeIs('corrections.*')" wire:navigate>
                                Anomalies et corrections
                            </flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Models\RegleAcademique::class)
                            <flux:sidebar.item icon="scale" :href="route('regles-academiques.index')" :current="request()->routeIs('regles-academiques.*')" wire:navigate>
                                Règles académiques
                            </flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Models\Classe::class)
                            <flux:sidebar.item icon="rectangle-group" :href="route('classes.index')" :current="request()->routeIs('classes.*')" wire:navigate>
                                Classes
                            </flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Models\Enseignant::class)
                            <flux:sidebar.item icon="user-circle" :href="route('enseignants.index')" :current="request()->routeIs('enseignants.*')" wire:navigate>
                                Enseignants
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif

                @can('viewAny', App\Models\User::class)
                    <flux:sidebar.group heading="Administration" class="grid">
                        <flux:sidebar.item icon="user-group" :href="route('utilisateurs.index')" :current="request()->routeIs('utilisateurs.*')" wire:navigate>
                            Utilisateurs
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="shield-check" :href="route('roles.index')" :current="request()->routeIs('roles.*')" wire:navigate>
                            Rôles et permissions
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="border-b border-line bg-surface lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <x-app-logo href="{{ route('dashboard') }}" wire:navigate class="ms-2" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            Paramètres
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            Se déconnecter
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
