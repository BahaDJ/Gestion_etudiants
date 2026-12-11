<x-layouts::auth title="Activer mon compte">
    <div class="flex flex-col gap-6">
        <x-auth-header title="Activer mon compte" description="Un compte a été créé pour vous par l'administration de l'établissement." />

        @if ($utilisateur === null)
            <flux:callout icon="exclamation-triangle" variant="warning">
                <flux:callout.heading>Lien inutilisable</flux:callout.heading>
                <flux:callout.text>{{ App\Services\InvitationCompteService::MESSAGE_INVALIDE }}</flux:callout.text>
            </flux:callout>
            <div class="text-center text-sm">
                <flux:link :href="route('login')">Aller à la page de connexion</flux:link>
            </div>
        @else
            <dl class="space-y-1 rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700">
                <div><dt class="inline text-zinc-500 dark:text-zinc-400">Titulaire :</dt> <dd class="inline font-medium">{{ $utilisateur->name }}</dd></div>
                <div><dt class="inline text-zinc-500 dark:text-zinc-400">Identifiant de connexion :</dt> <dd class="inline break-all font-medium">{{ $utilisateur->email }}</dd></div>
                <div><dt class="inline text-zinc-500 dark:text-zinc-400">Lien valable jusqu'au :</dt> <dd class="inline tabular">{{ $expireLe->timezone(config('app.timezone'))->format('d/m/Y à H:i') }}</dd></div>
            </dl>
            <flux:text class="text-sm">Si ces informations ne sont pas les vôtres, n'allez pas plus loin et prévenez l'administration.</flux:text>

            <form method="POST" action="{{ route('activation.store', ['jeton' => $jeton]) }}" class="flex flex-col gap-6">
                @csrf
                @error('jeton')
                    <flux:callout icon="exclamation-triangle" variant="danger"><flux:callout.text>{{ $message }}</flux:callout.text></flux:callout>
                @enderror

                <flux:input name="password" label="Mot de passe" type="password" required autofocus autocomplete="new-password" viewable
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}" />
                <flux:input name="password_confirmation" label="Confirmer le mot de passe" type="password" required autocomplete="new-password" viewable />

                <flux:button type="submit" variant="primary" class="w-full">Activer mon compte</flux:button>
            </form>
        @endif
    </div>
</x-layouts::auth>
