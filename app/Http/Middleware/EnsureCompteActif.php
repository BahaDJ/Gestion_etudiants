<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé perd immédiatement sa session, même ouverte avant la désactivation
 * (ou rétablie par un cookie « se souvenir de moi »).
 */
class EnsureCompteActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Les rôles sont relus à chaque requête (une seule requête SQL, au premier contrôle d'accès) :
        // un retrait de rôle s'applique immédiatement, même à une instance de compte réutilisée.
        $user?->unsetRelation('attributionsRoles');

        if ($user !== null && ! $user->actif) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->is('api/*')) {
                abort(401, 'Ce compte est désactivé.');
            }

            return redirect()->route('login')->withErrors(['email' => 'Ce compte est désactivé.']);
        }

        return $next($request);
    }
}
