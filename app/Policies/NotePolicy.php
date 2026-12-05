<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Note;
use App\Models\User;

class NotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aPermission(Permission::NotesVoir);
    }

    public function view(User $user, Note $note): bool
    {
        return $user->aPermission(Permission::NotesVoir);
    }

    public function create(User $user): bool
    {
        return $user->aPermission(Permission::NotesGerer);
    }

    public function update(User $user, Note $note): bool
    {
        return $user->aPermission(Permission::NotesGerer);
    }

    public function delete(User $user, Note $note): bool
    {
        return $user->aPermission(Permission::NotesGerer);
    }
}
