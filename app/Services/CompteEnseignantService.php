<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Liaison d'une fiche enseignant à un compte utilisateur (D09). Jamais par rapprochement d'e-mail :
 * uniquement par décision explicite d'un administrateur, journalisée.
 */
class CompteEnseignantService
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @throws ValidationException
     */
    public function lier(Enseignant $enseignant, User $user): Enseignant
    {
        if (! $user->hasRole(UserRole::Enseignant)) {
            throw ValidationException::withMessages(['user_id' => ['Seul un compte ayant le rôle « enseignant » peut être lié à une fiche enseignant.']]);
        }

        return DB::transaction(function () use ($enseignant, $user): Enseignant {
            $verrouille = Enseignant::query()->whereKey($enseignant->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouille->user_id !== null && $verrouille->user_id !== $user->id) {
                throw ValidationException::withMessages(['user_id' => ['Cette fiche est déjà liée à un autre compte : déliez-la d\'abord.']]);
            }

            if (Enseignant::query()->where('user_id', $user->id)->whereKeyNot($verrouille->id)->exists()) {
                throw ValidationException::withMessages(['user_id' => ['Ce compte est déjà lié à une autre fiche enseignant.']]);
            }

            $verrouille->user_id = $user->id;
            $verrouille->save();
            $this->journal->enregistrer('enseignant.compte_lie', $verrouille, ['user_id' => $user->id]);

            return $verrouille;
        });
    }

    public function delier(Enseignant $enseignant): Enseignant
    {
        return DB::transaction(function () use ($enseignant): Enseignant {
            $verrouille = Enseignant::query()->whereKey($enseignant->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouille->user_id !== null) {
                $this->journal->enregistrer('enseignant.compte_delie', $verrouille, ['user_id' => $verrouille->user_id]);
                $verrouille->user_id = null;
                $verrouille->save();
            }

            return $verrouille;
        });
    }
}
