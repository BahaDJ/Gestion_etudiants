<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\RoleService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Création sécurisée d'un compte administrateur : aucun identifiant n'est codé en dur
 * et le mot de passe est demandé en saisie masquée (jamais en argument, donc hors historique shell).
 */
#[Signature('user:create-admin {email : Adresse e-mail de l\'administrateur} {--name= : Nom affiché}')]
#[Description('Crée un compte administrateur (mot de passe saisi de façon masquée)')]
class CreateAdminUser extends Command
{
    public function handle(RoleService $roles): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $name = trim((string) ($this->option('name') ?: $this->ask('Nom')));

        $motDePasse = (string) $this->secret('Mot de passe');
        $confirmation = (string) $this->secret('Confirmer le mot de passe');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $motDePasse, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::default()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => $motDePasse,
        ]);
        // Ni « role » ni les rôles ne sont assignables en masse : affectation explicite et volontaire.
        // users.role (colonne historique gelée) reste renseignée par cohérence ; les droits viennent de user_roles.
        $user->role = UserRole::Admin;
        $user->email_verified_at = now();

        DB::transaction(function () use ($user, $roles): void {
            $user->save();
            $roles->attribuer($user, Role::SuperAdmin);
            $roles->attribuer($user, Role::AdminAcademique);
        });

        $this->info("Administrateur créé : {$email}");

        return self::SUCCESS;
    }
}
