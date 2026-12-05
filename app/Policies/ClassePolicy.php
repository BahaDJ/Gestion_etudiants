<?php

namespace App\Policies;

use App\Models\User;

class ClassePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
