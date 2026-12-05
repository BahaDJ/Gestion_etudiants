<!DOCTYPE html>
{{-- Pages d'authentification du starter kit : volontairement en anglais (CLAUDE.md). --}}
<html lang="en" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-brand-950 antialiased">
        <div class="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-2">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium" wire:navigate>
                    <span class="mb-1 flex size-10 items-center justify-center rounded-md bg-secondary-500 text-white">
                        <x-app-logo-icon class="size-6" />
                    </span>
                    <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
                </a>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
