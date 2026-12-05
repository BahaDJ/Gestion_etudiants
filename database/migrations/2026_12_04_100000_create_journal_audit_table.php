<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'audit des actions sensibles (D12, D17, D08, D09) : append-only, jamais modifié par l'application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_audit', function (Blueprint $table): void {
            $table->id();
            // La suppression d'un compte ne doit pas effacer la trace de ses actions.
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->string('action', 60);
            $table->string('cible_type', 60);
            $table->unsignedBigInteger('cible_id');
            $table->jsonb('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['cible_type', 'cible_id', 'id'], 'journal_audit_cible_index');
            $table->index('user_id', 'journal_audit_user_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_audit');
    }
};
