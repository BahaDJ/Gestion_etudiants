<?php

namespace App\Services;

use App\Models\JournalAudit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Journal d'audit append-only : qui a fait quoi, sur quoi, quand. Appelé à l'intérieur de la transaction
 * de l'action journalisée, pour qu'une action annulée ne laisse aucune trace et inversement.
 */
class JournalAuditService
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function enregistrer(string $action, Model $cible, array $details = []): JournalAudit
    {
        return JournalAudit::query()->create([
            'user_id' => Auth::id(),
            'action' => $action,
            'cible_type' => $cible->getTable(),
            'cible_id' => $cible->getKey(),
            'details' => $details === [] ? null : $details,
        ]);
    }

    /**
     * @return Collection<int, JournalAudit>
     */
    public function pour(Model $cible, int $limite = 50): Collection
    {
        return JournalAudit::query()
            ->with('user:id,name')
            ->where('cible_type', $cible->getTable())
            ->where('cible_id', $cible->getKey())
            ->orderByDesc('id')
            ->limit($limite)
            ->get();
    }
}
