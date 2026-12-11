<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Services\InvitationCompteService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::define('voir-statistiques', fn (User $user): bool => $user->aPermission(Permission::StatistiquesVoir));

        // Chaque permission du catalogue est aussi une capacité de Gate : @can('utilisateurs.gerer').
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->aPermission($permission));
        }

        // Dernière connexion ; un compte antérieur aux invitations qui se connecte avec son mot de passe est activé.
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                User::query()->whereKey($event->user->id)->update(['derniere_connexion_le' => now()]);
                app(InvitationCompteService::class)->constaterActivation($event->user, 'connexion');
            }
        });

        // Page publique d'activation : limitée par adresse IP (le jeton n'est jamais une clé de limitation).
        RateLimiter::for('activation', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));

        $this->configurerCourrielsAuthentification();
    }

    /**
     * Textes français des courriels d'authentification ; les liens restent ceux du framework (même route, même jeton,
     * même signature), seule la rédaction change.
     */
    protected function configurerCourrielsAuthentification(): void
    {
        ResetPassword::toMailUsing(fn (CanResetPassword $notifiable, string $token): MailMessage => (new MailMessage)
            ->subject('Réinitialisation de votre mot de passe')
            ->line('Vous recevez ce message car une réinitialisation du mot de passe de votre compte a été demandée.')
            ->action('Choisir un nouveau mot de passe', url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false)))
            ->line('Ce lien expire dans '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutes.')
            ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : votre mot de passe reste inchangé.'));

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url): MailMessage => (new MailMessage)
            ->subject('Vérification de votre adresse e-mail')
            ->line('Pour confirmer votre adresse e-mail, utilisez le bouton ci-dessous.')
            ->action('Vérifier mon adresse e-mail', $url)
            ->line('Si vous n\'avez pas de compte sur la plateforme, ignorez ce message.'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
