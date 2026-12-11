<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Liaison d'une fiche étudiant à un compte utilisateur, sur le modèle de D09 (CompteEnseignantService) :
 * jamais par rapprochement d'e-mail ou de nom, uniquement par décision explicite, verrouillée et journalisée.
 * Une liaison existante n'est jamais remplacée : il faut d'abord la délier.
 */
class CompteEtudiantService
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @throws ValidationException
     */
    public function lier(Etudiant $etudiant, User $user): Etudiant
    {
        if (! $user->aRole(Role::Etudiant)) {
            throw ValidationException::withMessages(['user_id' => ['Seul un compte ayant le rôle « étudiant » peut être lié à une fiche étudiant.']]);
        }

        return DB::transaction(function () use ($etudiant, $user): Etudiant {
            $verrouille = Etudiant::query()->whereKey($etudiant->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouille->user_id !== null && $verrouille->user_id !== $user->id) {
                throw ValidationException::withMessages(['user_id' => ['Cette fiche est déjà liée à un autre compte : déliez-la d\'abord.']]);
            }

            if (Etudiant::query()->where('user_id', $user->id)->whereKeyNot($verrouille->id)->exists()) {
                throw ValidationException::withMessages(['user_id' => ['Ce compte est déjà lié à une autre fiche étudiant.']]);
            }

            if ($verrouille->user_id === null) {
                $verrouille->user_id = $user->id;
                $verrouille->save();
                $this->journal->enregistrer('etudiant.compte_lie', $verrouille, ['user_id' => $user->id]);
            }

            return $verrouille;
        });
    }

    public function delier(Etudiant $etudiant): Etudiant
    {
        return DB::transaction(function () use ($etudiant): Etudiant {
            $verrouille = Etudiant::query()->whereKey($etudiant->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouille->user_id !== null) {
                $this->journal->enregistrer('etudiant.compte_delie', $verrouille, ['user_id' => $verrouille->user_id]);
                $verrouille->user_id = null;
                $verrouille->save();
            }

            return $verrouille;
        });
    }
}
