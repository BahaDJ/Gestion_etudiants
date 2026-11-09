<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage : ->middleware('role:admin') ou 'role:admin,enseignant'.
 * Garde grossière par groupe de routes ; les Policies restent la référence pour chaque action.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        $autorises = array_filter(array_map(UserRole::tryFrom(...), $roles));

        if (! $user->hasRole(...$autorises)) {
            abort(403);
        }

        return $next($request);
    }
}
