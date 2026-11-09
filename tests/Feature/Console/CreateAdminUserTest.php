<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates an administrator with a hashed password', function (): void {
    $this->artisan('user:create-admin', ['email' => 'Admin@Exemple.tn', '--name' => 'Admin Test'])
        ->expectsQuestion('Mot de passe', 'Un-Mot-De-Passe-Solide-42!')
        ->expectsQuestion('Confirmer le mot de passe', 'Un-Mot-De-Passe-Solide-42!')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'admin@exemple.tn')->firstOrFail();

    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->password)->not->toBe('Un-Mot-De-Passe-Solide-42!')
        ->and(Hash::check('Un-Mot-De-Passe-Solide-42!', $admin->password))->toBeTrue();
});

it('refuses a mismatched password confirmation and creates nothing', function (): void {
    $this->artisan('user:create-admin', ['email' => 'admin@exemple.tn', '--name' => 'Admin'])
        ->expectsQuestion('Mot de passe', 'Un-Mot-De-Passe-Solide-42!')
        ->expectsQuestion('Confirmer le mot de passe', 'autre')
        ->assertFailed();

    expect(User::query()->where('email', 'admin@exemple.tn')->exists())->toBeFalse();
});

it('refuses an e-mail that is already used', function (): void {
    User::factory()->create(['email' => 'admin@exemple.tn']);

    $this->artisan('user:create-admin', ['email' => 'admin@exemple.tn', '--name' => 'Admin'])
        ->expectsQuestion('Mot de passe', 'Un-Mot-De-Passe-Solide-42!')
        ->expectsQuestion('Confirmer le mot de passe', 'Un-Mot-De-Passe-Solide-42!')
        ->assertFailed();
});
