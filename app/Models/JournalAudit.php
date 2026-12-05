<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Entrée du journal d'audit, écrite uniquement par App\Services\JournalAuditService.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $action
 * @property string $cible_type
 * @property int $cible_id
 * @property array<string, mixed>|null $details
 * @property Carbon $created_at
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'action', 'cible_type', 'cible_id', 'details'])]
class JournalAudit extends Model
{
    protected $table = 'journal_audit';

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
