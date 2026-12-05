<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D09 : un compte utilisateur peut être lié à au plus une fiche enseignant (et inversement).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignants', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->unique('enseignants_user_id_unique')
                ->constrained('users')->restrictOnUpdate()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
