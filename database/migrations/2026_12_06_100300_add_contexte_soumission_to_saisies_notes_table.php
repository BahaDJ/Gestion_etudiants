<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D-GOV-03 : instantané de l'effectif à la soumission. Chaque saisie retient la classe et l'inscription active de
 * l'étudiant au moment où la feuille est soumise ; un changement ultérieur est un « écart » qui bloque
 * approbation et publication jusqu'à sa résolution explicite (journalisée).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saisies_notes', function (Blueprint $table): void {
            $table->foreignId('classe_id_soumission')->nullable()->constrained('classes')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('inscription_id_soumission')->nullable()->constrained('inscriptions')->restrictOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('saisies_notes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inscription_id_soumission');
            $table->dropConstrainedForeignId('classe_id_soumission');
        });
    }
};
