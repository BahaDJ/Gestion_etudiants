<!DOCTYPE html>
{{-- Mise en page de toutes les pages d'authentification (connexion, mot de passe, activation, vérification). --}}
@php($etab = config('scolarite.etablissement'))
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-surface antialiased">
        <div class="grid min-h-svh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            {{-- Volet institutionnel (grand écran uniquement). --}}
            <aside class="relative hidden flex-col justify-between overflow-hidden bg-brand-950 p-10 text-white lg:flex xl:p-14">
                <div class="absolute inset-x-0 top-0 h-1 bg-secondary-500" aria-hidden="true"></div>
                <a href="{{ route('home') }}" class="self-start rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white">
                    <img src="{{ asset('images/etablissement/logo-fst-sidi-bouzid-horizontal.png') }}" alt="{{ $etab['nom'] }} — retour à l'accueil" width="620" height="98" class="h-12 w-auto">
                </a>

                <div class="max-w-md">
                    <p class="text-sm font-semibold tracking-wide text-secondary-300 uppercase">{{ $etab['universite'] }}</p>
                    <p class="mt-3 text-3xl font-semibold tracking-tight text-balance">{{ $etab['plateforme'] }}</p>
                    <p class="mt-4 leading-relaxed text-brand-100">L'espace numérique de la scolarité : dossiers, notes et résultats académiques, au même endroit.</p>
                    <img src="{{ asset('images/etablissement/campus-jardins.webp') }}" alt="" width="476" height="135"
                        class="mt-10 aspect-[476/135] w-full rounded-xl object-cover opacity-90 shadow-2xl ring-1 ring-white/10">
                </div>

                <p class="text-xs text-brand-200">© {{ now()->year }} {{ $etab['nom'] }}</p>
            </aside>

            {{-- Formulaire. --}}
            <main class="flex flex-col">
                <div class="flex flex-1 flex-col items-center justify-center px-6 py-12 sm:px-10">
                    <div class="flex w-full max-w-sm flex-col gap-8">
                        <a href="{{ route('home') }}" class="flex items-center gap-3 self-start rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-white p-1 ring-1 ring-line">
                                <x-app-logo-icon class="size-full" />
                            </span>
                            <span class="leading-tight">
                                <span class="block text-sm font-semibold text-zinc-900 dark:text-white">{{ $etab['plateforme'] }}</span>
                                <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $etab['nom'] }}</span>
                            </span>
                        </a>
                        <div class="flex flex-col gap-6">
                            {{ $slot }}
                        </div>
                    </div>
                </div>
                <footer class="px-6 py-5 text-center text-xs text-zinc-500 sm:px-10 dark:text-zinc-400">
                    {{ $etab['universite'] }} · Service de la scolarité · <a href="{{ route('home') }}" class="underline-offset-2 hover:underline">Accueil</a>
                </footer>
            </main>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
