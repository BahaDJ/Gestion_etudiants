<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expansion non destructive : une classe peut être rattachée à un programme et une note à la
 * configuration de matière exacte qui s'appliquait au moment de la saisie. Les deux colonnes sont
 * nullables : les classes et notes existantes ne sont pas modifiées et ne se voient attribuer aucun
 * contexte académique par déduction (décisions D08 et D11).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException(
                'Les migrations du domaine scolarité exigent PostgreSQL (index d\'unicité insensibles à la casse et contraintes CHECK).'
            );
        }

        Schema::table('classes', function (Blueprint $table): void {
            $table->foreignId('programme_id')->nullable()
                ->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->index('programme_id', 'classes_programme_id_index');
        });

        Schema::table('notes', function (Blueprint $table): void {
            $table->foreignId('programme_matiere_id')->nullable()
                ->constrained('programme_matieres')->restrictOnUpdate()->restrictOnDelete();
            $table->index(['etudiant_id', 'programme_matiere_id'], 'notes_etudiant_programme_matiere_index');
            $table->index('programme_matiere_id', 'notes_programme_matiere_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->dropIndex('notes_programme_matiere_id_index');
            $table->dropIndex('notes_etudiant_programme_matiere_index');
            $table->dropConstrainedForeignId('programme_matiere_id');
        });

        Schema::table('classes', function (Blueprint $table): void {
            $table->dropIndex('classes_programme_id_index');
            $table->dropConstrainedForeignId('programme_id');
        });
    }
};
