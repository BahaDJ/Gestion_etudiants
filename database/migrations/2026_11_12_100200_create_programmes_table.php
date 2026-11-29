<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Programmes (curriculums) : spécialité × année universitaire × niveau.
 *
 * Un programme « brouillon » peut exister sans spécialité ni année (cas des données importées
 * dont l'année n'est pas confirmée) ; un programme « valide » exige les deux (contrainte CHECK).
 * « reference_import » identifie de façon stable un programme créé par l'import officiel.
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

        Schema::create('programmes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('specialite_id')->nullable()
                ->constrained('specialites')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('annee_universitaire_id')->nullable()
                ->constrained('annees_universitaires')->restrictOnUpdate()->restrictOnDelete();
            $table->string('niveau', 2);
            $table->string('statut', 10)->default('brouillon');
            $table->string('reference_import', 60)->nullable()->unique();
            $table->string('intitule_source', 255)->nullable();
            $table->string('source_document', 255)->nullable();
            $table->timestamps();

            $table->unique(['specialite_id', 'annee_universitaire_id', 'niveau'], 'programmes_specialite_annee_niveau_unique');
            $table->index('annee_universitaire_id', 'programmes_annee_universitaire_id_index');
            $table->index('statut', 'programmes_statut_index');
        });

        DB::statement("ALTER TABLE programmes ADD CONSTRAINT programmes_niveau_valide CHECK (niveau IN ('L1', 'L2', 'L3'))");
        DB::statement("ALTER TABLE programmes ADD CONSTRAINT programmes_statut_valide CHECK (statut IN ('brouillon', 'valide', 'archive'))");
        DB::statement("ALTER TABLE programmes ADD CONSTRAINT programmes_valide_exige_specialite_et_annee CHECK (statut <> 'valide' OR (specialite_id IS NOT NULL AND annee_universitaire_id IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('programmes');
    }
};
