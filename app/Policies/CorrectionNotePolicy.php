<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\StatutCorrectionNote;
use App\Models\CorrectionNote;
use App\Models\User;

class CorrectionNotePolicy
{
    public function decider(User $user, CorrectionNote $correction): bool
    {
        return $correction->statut === StatutCorrectionNote::EnAttente
            && $user->aPermission(Permission::NotesValider)
            // D-GOV-01 : le demandeur ne décide jamais sa propre demande (règle fixe, sans réglage).
            && $correction->demandee_par !== $user->id;
    }
}
