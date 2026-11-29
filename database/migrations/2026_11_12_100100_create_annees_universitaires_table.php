<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Années universitaires (ex. « 2026-2027 »). Aucune année n'est créée par cette migration
 * (décision D01 : l'année des fiches matières n'est pas connue).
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

        Schema::create('annees_universitaires', function (Blueprint $table): void {
            $table->id();
            $table->string('libelle', 9)->unique();
            $table->date('date_debut');
            $table->date('date_fin');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE annees_universitaires ADD CONSTRAINT annees_universitaires_libelle_format CHECK (libelle ~ '^[0-9]{4}-[0-9]{4}$')");
        DB::statement('ALTER TABLE annees_universitaires ADD CONSTRAINT annees_universitaires_dates_ordonnees CHECK (date_fin > date_debut)');
    }

    public function down(): void
    {
        Schema::dropIfExists('annees_universitaires');
    }
};
