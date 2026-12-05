<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class ClassePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::StructureVoir);
    }
}
