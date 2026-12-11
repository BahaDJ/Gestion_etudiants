<x-layouts::auth title="Connexion">
    <div class="flex flex-col gap-6">
        <x-auth-header title="Bienvenue" description="Connectez-vous avec l'adresse e-mail de votre compte." />

        <x-auth-session-status :status="session('status')" />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="email"
                label="Adresse e-mail"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="prenom.nom@exemple.tn"
            />

            <div class="flex flex-col gap-2">
                <flux:input
                    name="password"
                    label="Mot de passe"
                    type="password"
                    required
                    autocomplete="current-password"
                    viewable
                />

                @if (Route::has('password.request'))
                    <flux:link class="self-end text-sm" :href="route('password.request')" wire:navigate>
                        Mot de passe oublié ?
                    </flux:link>
                @endif
            </div>

            <flux:checkbox name="remember" label="Se souvenir de moi" :checked="old('remember')" />

            <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">
                Se connecter
            </flux:button>
        </form>

        {{-- Pas d'inscription publique : les comptes sont créés par l'administration (invitation). --}}
        <flux:text class="text-sm">Vous n'avez pas encore de compte ? Il est créé par le service de la scolarité, qui vous envoie un lien d'activation.</flux:text>
    </div>
</x-layouts::auth>
