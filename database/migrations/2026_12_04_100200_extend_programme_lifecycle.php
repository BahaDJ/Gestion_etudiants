<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D17 / D01 : cycle de vie d'un programme (sur-ensemble des statuts existants, aucune donnée transformée)
 * et provenance d'un programme dupliqué.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE programmes DROP CONSTRAINT programmes_statut_valide');
        DB::statement("ALTER TABLE programmes ADD CONSTRAINT programmes_statut_valide CHECK (statut IN ('brouillon', 'en_revue', 'a_corriger', 'approuve', 'valide', 'archive'))");
        DB::statement('ALTER TABLE programmes DROP CONSTRAINT programmes_valide_exige_specialite_et_annee');
        DB::statement("ALTER TABLE programmes ADD CONSTRAINT programmes_valide_exige_specialite_et_annee CHECK (statut NOT IN ('approuve', 'valide') OR (specialite_id IS NOT NULL AND annee_universitaire_id IS NOT NULL))");

        Schema::table('programmes', function (Blueprint $table): void {
            $table->foreignId('programme_source_id')->nullable()
                ->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
        });
    }

    /**
     * Échoue (volontairement) si des programmes utilisent déjà un statut du nouveau cycle.
     */
    public function down(): void
    {
        Schema::table('programmes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('programme_source_id');
        });

        DB::statement('ALTER TABLE programmes DROP CONSTRAINT programmes_valide_exige_specialite_et_annee');
        DB::statement("ALTER TABLE programmes ADD CONSTRAINT programmes_valide_exige_specialite_et_annee CHECK (statut <> 'valide' OR (specialite_id IS NOT NULL AND annee_universitaire_id IS NOT NULL))");
        DB::statement('ALTER TABLE programmes DROP CONSTRAINT programmes_statut_valide');
        DB::statement("ALTER TABLE programmes ADD CONSTRAINT programmes_statut_valide CHECK (statut IN ('brouillon', 'valide', 'archive'))");
    }
};
