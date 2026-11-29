<?php

namespace App\Policies;

use App\Models\ProgrammeMatiere;
use App\Models\User;

class ProgrammeMatierePolicy
{
    public function view(User $user, ProgrammeMatiere $programmeMatiere): bool
    {
        return $user->isAdmin();
    }
}
