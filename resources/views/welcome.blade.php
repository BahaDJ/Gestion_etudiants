@php
    $etab = config('scolarite.etablissement');
    $fonctions = [
        ['icon' => 'users', 'titre' => 'Gestion des étudiants', 'texte' => 'Dossiers, inscriptions par classe et année universitaire, comptes personnels créés par l\'administration.'],
        ['icon' => 'book-open', 'titre' => 'Gestion des matières', 'texte' => 'Programmes officiels structurés en unités d\'enseignement (UE) et éléments constitutifs (ECUE), coefficients et règles d\'évaluation.'],
        ['icon' => 'pencil-square', 'titre' => 'Gestion des notes', 'texte' => 'Saisie des notes de DS, d\'examen et de TP sur des feuilles par matière, soumises puis publiées.'],
        ['icon' => 'calculator', 'titre' => 'Calcul automatique des moyennes', 'texte' => 'Moyennes par matière et moyennes pondérées par les coefficients, calculées au centième près, sans arrondi intermédiaire.'],
        ['icon' => 'academic-cap', 'titre' => 'Suivi des résultats académiques', 'texte' => 'Résultats par UE, semestre et année, sessions de contrôle et progression, établis selon les règles approuvées.'],
        ['icon' => 'identification', 'titre' => 'Espaces enseignant et étudiant', 'texte' => 'Chaque enseignant retrouve ses affectations ; chaque étudiant consulte son dossier, ses notes publiées et son parcours.'],
    ];
    $atouts = [
        ['icon' => 'shield-check', 'titre' => 'Accès maîtrisés', 'texte' => 'Chaque profil n\'accède qu\'à ce qui relève de sa mission : administration, coordination, enseignement ou consultation.'],
        ['icon' => 'check-badge', 'titre' => 'Calculs fiables', 'texte' => 'Une seule méthode de calcul, appliquée partout, à partir des seules données validées.'],
        ['icon' => 'document-magnifying-glass', 'titre' => 'Traçabilité', 'texte' => 'Les opérations sensibles et les corrections de données sont journalisées et soumises à validation.'],
        ['icon' => 'squares-2x2', 'titre' => 'Information centralisée', 'texte' => 'Étudiants, programmes, notes et résultats réunis dans un même outil, au service de la scolarité.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head', ['title' => 'Accueil'])
    </head>
    <body class="min-h-screen bg-canvas text-zinc-800 antialiased dark:text-zinc-200">
        <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-brand-800">Aller au contenu</a>

        {{-- En-tête et accroche : bandeau institutionnel bleu nuit (le logo officiel a un texte blanc). --}}
        <div class="relative overflow-hidden bg-brand-950 text-white">
            <div class="absolute inset-x-0 top-0 h-1 bg-secondary-500" aria-hidden="true"></div>

            <header class="relative mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-5">
                <a href="{{ route('home') }}" class="shrink rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white">
                    <img src="{{ asset('images/etablissement/logo-fst-sidi-bouzid-horizontal.png') }}" alt="{{ $etab['nom'] }}" width="620" height="98" class="h-10 w-auto sm:h-12">
                </a>
                <nav aria-label="Navigation principale" class="flex shrink-0 items-center gap-6 text-sm">
                    <a href="#plateforme" class="hidden text-brand-100 hover:text-white md:inline">La plateforme</a>
                    <a href="#etablissement" class="hidden text-brand-100 hover:text-white md:inline">L'établissement</a>
                    @auth
                        <a href="{{ route('dashboard') }}" class="rounded-md bg-white px-4 py-2 font-medium text-brand-900 hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Mon espace</a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-md bg-white px-4 py-2 font-medium text-brand-900 hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Se connecter</a>
                    @endauth
                </nav>
            </header>

            <section class="relative mx-auto grid max-w-6xl items-center gap-12 px-6 pt-10 pb-20 lg:grid-cols-[1.1fr_1fr] lg:pt-16 lg:pb-24">
                <div>
                    <p class="text-sm font-semibold tracking-wide text-secondary-300 uppercase">{{ $etab['universite'] }} · Service de la scolarité</p>
                    <h1 class="mt-4 text-4xl font-semibold tracking-tight text-balance sm:text-5xl">{{ $etab['plateforme'] }}</h1>
                    <p class="mt-6 max-w-xl text-lg leading-relaxed text-brand-100">
                        La plateforme numérique de la {{ $etab['nom'] }} pour le suivi de la scolarité : dossiers des étudiants, programmes et matières, saisie des notes et résultats académiques.
                    </p>
                    <div class="mt-10 flex flex-wrap gap-3">
                        @auth
                            <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 rounded-md bg-white px-5 py-3 font-medium text-brand-900 shadow-sm hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                                Accéder à mon espace <flux:icon.arrow-right variant="micro" />
                            </a>
                        @else
                            <a href="{{ route('login') }}" class="inline-flex items-center gap-2 rounded-md bg-white px-5 py-3 font-medium text-brand-900 shadow-sm hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                                Se connecter <flux:icon.arrow-right variant="micro" />
                            </a>
                        @endauth
                        <a href="#plateforme" class="inline-flex items-center rounded-md px-5 py-3 font-medium text-white ring-1 ring-white/30 hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                            Découvrir la plateforme
                        </a>
                    </div>
                </div>

                <figure class="relative">
                    <div class="absolute -inset-3 rounded-2xl bg-secondary-500/15 blur-2xl" aria-hidden="true"></div>
                    <img src="{{ asset('images/etablissement/campus-batiment-administratif.webp') }}" alt="Bâtiment administratif de la faculté, sur le campus de Sidi Bouzid" width="476" height="135"
                        class="relative aspect-[476/135] w-full max-w-[476px] rounded-xl object-cover shadow-2xl ring-1 ring-white/10 lg:ms-auto">
                    <figcaption class="relative mt-3 text-sm text-brand-200 lg:text-end">Campus universitaire de Sidi Bouzid</figcaption>
                </figure>
            </section>
        </div>

        <main id="contenu">
            {{-- Présentation et fonctionnalités réellement disponibles. --}}
            <section id="plateforme" class="mx-auto max-w-6xl scroll-mt-6 px-6 py-20">
                <div class="max-w-3xl">
                    <p class="text-sm font-semibold tracking-wide text-secondary-700 uppercase dark:text-secondary-300">La plateforme</p>
                    <h2 class="mt-3 text-3xl font-semibold tracking-tight text-zinc-900 dark:text-white">Une gestion académique centralisée</h2>
                    <p class="mt-4 text-lg leading-relaxed text-zinc-600 dark:text-zinc-400">
                        Administration, coordinateurs de programme, enseignants et étudiants travaillent sur les mêmes données de référence. Les programmes officiels, les notes et les résultats y sont tenus à jour en un seul lieu.
                    </p>
                </div>

                <ul class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($fonctions as $f)
                        <li class="app-card p-6">
                            <div class="inline-flex rounded-lg bg-brand-50 p-2.5 text-brand-700 dark:bg-brand-950 dark:text-brand-300">
                                <flux:icon :name="$f['icon']" class="size-6" />
                            </div>
                            <h3 class="mt-4 font-semibold text-zinc-900 dark:text-white">{{ $f['titre'] }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $f['texte'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>

            {{-- Apports. --}}
            <section class="border-y border-line bg-surface">
                <div class="mx-auto max-w-6xl px-6 py-20">
                    <h2 class="text-3xl font-semibold tracking-tight text-zinc-900 dark:text-white">Pourquoi une plateforme unique ?</h2>
                    <dl class="mt-12 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($atouts as $a)
                            <div class="border-s-2 border-secondary-500 ps-5">
                                <dt class="flex items-center gap-2 font-semibold text-zinc-900 dark:text-white">
                                    <flux:icon :name="$a['icon']" variant="outline" class="size-5 text-brand-600 dark:text-brand-300" />
                                    {{ $a['titre'] }}
                                </dt>
                                <dd class="mt-2 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $a['texte'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </section>

            {{-- Établissement : uniquement des informations vérifiées (config/scolarite.php). --}}
            <section id="etablissement" class="mx-auto max-w-6xl scroll-mt-6 px-6 py-20">
                <div class="grid gap-10 lg:grid-cols-[1fr_1.4fr] lg:items-center">
                    <div>
                        <p class="text-sm font-semibold tracking-wide text-secondary-700 uppercase dark:text-secondary-300">L'établissement</p>
                        <h2 class="mt-3 text-3xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ $etab['nom'] }}</h2>
                        <p class="mt-2 text-lg text-zinc-600 dark:text-zinc-400" lang="ar" dir="rtl">{{ $etab['nom_ar'] }}</p>
                        <p class="mt-6 leading-relaxed text-zinc-600 dark:text-zinc-400">
                            Établissement d'enseignement supérieur relevant de l'{{ $etab['universite'] }}, implanté sur le campus universitaire de Sidi Bouzid.
                        </p>
                        <a href="{{ $etab['site_web'] }}" rel="noopener" class="mt-6 inline-flex items-center gap-1.5 font-medium text-brand-700 hover:underline dark:text-brand-300">
                            Site officiel de la faculté <flux:icon.arrow-top-right-on-square variant="micro" />
                        </a>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <img src="{{ asset('images/etablissement/campus-jardins.webp') }}" alt="Jardins et palmiers devant les bâtiments d'enseignement" width="476" height="135" loading="lazy"
                            class="col-span-2 aspect-[476/135] w-full rounded-xl object-cover">
                        <img src="{{ asset('images/etablissement/campus-fontaine.webp') }}" alt="Fontaine et allées du campus" width="476" height="135" loading="lazy"
                            class="col-span-2 aspect-[476/135] w-full rounded-xl object-cover sm:col-span-1">
                        <div class="col-span-2 flex items-center rounded-xl bg-brand-950 p-5 text-sm leading-relaxed text-brand-100 sm:col-span-1">
                            {{ $etab['adresse'] }}
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="bg-brand-950 text-brand-100">
            <div class="mx-auto grid max-w-6xl gap-10 px-6 py-12 sm:grid-cols-[auto_1fr_auto] sm:items-start">
                <img src="{{ asset('images/etablissement/logo-fst-sidi-bouzid-vertical.png') }}" alt="{{ $etab['nom'] }}" width="147" height="176" loading="lazy" class="h-28 w-auto">
                <div class="text-sm leading-relaxed">
                    <p class="font-semibold text-white">{{ $etab['nom'] }}</p>
                    <p>{{ $etab['universite'] }}</p>
                    <p class="mt-3">{{ $etab['adresse'] }}</p>
                </div>
                <nav aria-label="Liens du pied de page" class="flex flex-col gap-2 text-sm">
                    <a href="#plateforme" class="hover:text-white">La plateforme</a>
                    <a href="#etablissement" class="hover:text-white">L'établissement</a>
                    <a href="{{ $etab['site_web'] }}" rel="noopener" class="hover:text-white">Site officiel</a>
                    <a href="{{ route('login') }}" class="hover:text-white">Se connecter</a>
                </nav>
            </div>
            <div class="border-t border-white/10">
                <p class="mx-auto max-w-6xl px-6 py-5 text-xs text-brand-200">© {{ now()->year }} {{ $etab['nom'] }} · {{ $etab['plateforme'] }}</p>
            </div>
        </footer>
    </body>
</html>
