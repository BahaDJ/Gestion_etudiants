<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sessions d'un compte (pilote « database » de config/session.php). Avec un autre pilote, la liste est vide
 * et la révocation se limite au jeton « se souvenir de moi » ; EnsureCompteActif couvre la désactivation.
 */
class SessionsUtilisateurService
{
    /**
     * @return Collection<int, array{ip: ?string, navigateur: string, derniere_activite: Carbon}>
     */
    public function lister(User $user): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get(['ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $s): array => [
                'ip' => is_string($s->ip_address) ? $s->ip_address : null,
                'navigateur' => Str::limit((string) $s->user_agent, 80),
                'derniere_activite' => Carbon::createFromTimestamp($s->last_activity),
            ]);
    }

    /**
     * Ferme toutes les sessions du compte et invalide le cookie « se souvenir de moi ».
     */
    public function revoquer(User $user): int
    {
        DB::table('users')->where('id', $user->id)->update(['remember_token' => Str::random(60)]);

        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
    }
}
