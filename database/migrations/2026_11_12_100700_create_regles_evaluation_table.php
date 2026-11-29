<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pondérations d'évaluation d'une configuration de matière (une ligne par composante).
 * Chaque poids est dans ]0 ; 100]. Le total de 100 est exigé par RegleEvaluationService et revérifié
 * à chaque calcul : une contrainte CHECK ne peut pas sommer plusieurs lignes, et un déclencheur différé
 * n'a pas pu être validé sans accès à PostgreSQL (voir docs/ACADEMIC_SUBJECTS_IMPLEMENTATION_REPORT.md).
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

        Schema::create('regles_evaluation', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programme_matiere_id')
                ->constrained('programme_matieres')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('composante_evaluation_id')
                ->constrained('composantes_evaluation')->restrictOnUpdate()->restrictOnDelete();
            $table->decimal('poids', 5, 2);
            $table->timestamps();

            $table->unique(['programme_matiere_id', 'composante_evaluation_id'], 'regles_evaluation_matiere_composante_unique');
            $table->index('composante_evaluation_id', 'regles_evaluation_composante_index');
        });

        DB::statement('ALTER TABLE regles_evaluation ADD CONSTRAINT regles_evaluation_poids_valide CHECK (poids > 0 AND poids <= 100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('regles_evaluation');
    }
};
