<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comme D09 pour les enseignants : un compte est lié à au plus une fiche étudiant, et inversement.
 * La suppression d'un compte délie la fiche sans la supprimer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etudiants', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->unique('etudiants_user_id_unique')
                ->constrained('users')->restrictOnUpdate()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('etudiants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
