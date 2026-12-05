<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde grossière par groupe de routes : ->middleware('permission:etudiants.voir,notes.voir') (au moins une).
 * Sans argument : n'importe quelle permission d'administration. Les Policies restent la référence
 * pour chaque action et pour le périmètre (programme coordonné, fiche liée…).
 */
class EnsureUserHasPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        $requises = $permissions === []
            ? Permission::administration()
            : array_map(static fn (string $code): Permission => Permission::from($code), $permissions);

        if (! $user->aPermission(...$requises)) {
            abort(403);
        }

        return $next($request);
    }
}
