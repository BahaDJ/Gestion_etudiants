<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::Etudiant,
        ];
    }

    /**
     * Rôles attribués après création (table user_roles), comme le ferait RoleService, sans journal.
     */
    public function avecRoles(Role ...$roles): static
    {
        return $this->afterCreating(function (User $user) use ($roles): void {
            foreach ($roles as $role) {
                DB::table('user_roles')->insertOrIgnore(['user_id' => $user->id, 'role' => $role->value]);
            }

            $user->unsetRelation('attributionsRoles');
        });
    }

    /** Équivalent d'un ancien compte « admin » après migration : super-administrateur + administrateur académique. */
    public function admin(): static
    {
        return $this->state(fn (): array => ['role' => UserRole::Admin])->avecRoles(Role::SuperAdmin, Role::AdminAcademique);
    }

    public function enseignant(): static
    {
        return $this->state(fn (): array => ['role' => UserRole::Enseignant])->avecRoles(Role::Enseignant);
    }

    public function etudiant(): static
    {
        return $this->state(fn (): array => ['role' => UserRole::Etudiant])->avecRoles(Role::Etudiant);
    }

    public function inactif(): static
    {
        return $this->state(fn (): array => ['actif' => false]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
