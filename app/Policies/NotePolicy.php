<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Note;
use App\Models\User;

/**
 * Gestion directe des notes (/notes, /api/notes). Une note rattachée à une matière de programme ne s'écrit
 * que par le cycle des feuilles de notes (publication, puis correction) : la gestion directe ne couvre que
 * le chemin historique sans programme (D11).
 */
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
        return $user->aPermission(Permission::NotesGerer) && $note->programme_matiere_id === null;
    }

    public function delete(User $user, Note $note): bool
    {
        return $user->aPermission(Permission::NotesGerer) && $note->programme_matiere_id === null;
    }
}
