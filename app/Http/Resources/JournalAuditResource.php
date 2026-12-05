<?php

namespace App\Http\Resources;

use App\Models\JournalAudit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entrée de journal : nom de l'auteur seulement (jamais son e-mail).
 *
 * @mixin JournalAudit
 */
class JournalAuditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'auteur' => $this->user?->name,
            'details' => $this->details,
            'date' => $this->created_at->toIso8601String(),
        ];
    }
}
