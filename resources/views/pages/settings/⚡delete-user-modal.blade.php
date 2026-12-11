<?php

use App\Concerns\PasswordValidationRules;
use App\Enums\Role;
use App\Livewire\Actions\Logout;
use App\Services\RoleService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        $user = Auth::user();

        // Un compte rattaché à une fiche académique n'est jamais supprimé par son titulaire : la fiche perdrait son
        // accès sans trace. L'administration le désactive (l'historique académique est conservé).
        if ($user->etudiant()->exists() || $user->enseignant()->exists()) {
            throw ValidationException::withMessages(['password' => 'Votre compte est rattaché à votre dossier académique : il ne peut pas être supprimé ici. Contactez l\'administration.']);
        }

        // Le dernier super-administrateur actif ne peut pas supprimer son compte (verrou dans la transaction).
        // La déconnexion précède la suppression : elle réenregistre le jeton « se souvenir de moi » du compte.
        DB::transaction(function () use ($user, $logout): void {
            if ($user->aRole(Role::SuperAdmin)) {
                app(RoleService::class)->verifierPasDernierSuperAdmin($user);
            }

            $logout();
            $user->delete();
        });

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

            <flux:subheading>
                {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.') }}
            </flux:subheading>
        </div>

        <flux:input wire:model="password" :label="__('Password')" type="password" viewable />
        <flux:error name="role" />

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                {{ __('Delete account') }}
            </flux:button>
        </div>
    </form>
</flux:modal>
