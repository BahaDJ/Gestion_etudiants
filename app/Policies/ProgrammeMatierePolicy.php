<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ProgrammeMatiere;
use App\Models\User;

class ProgrammeMatierePolicy
{
    public function view(User $user, ProgrammeMatiere $programmeMatiere): bool
    {
        if ($user->aPermission(Permission::ProgrammesVoir)) {
            return true;
        }

        return $user->coordonne($programmeMatiere->unite->programme);
    }
}
