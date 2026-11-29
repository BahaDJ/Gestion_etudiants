<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Configuration d'un ECUE (matière) dans une UE d'un programme : heures, crédits, coefficient,
 * statut de l'évaluation. Toute valeur inconnue est NULL (jamais 0). Le code ECUE n'est PAS unique
 * (les fiches réutilisent des codes) : il n'est qu'un attribut, indexé. « code_ecue » est le code du
 * tableau §3.1, « code_ecue_annexe » celui de l'annexe ; leurs écarts sont conservés tels quels.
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

        Schema::create('programme_matieres', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unite_enseignement_id')
                ->constrained('unites_enseignement')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('matiere_id')
                ->constrained('matieres')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('code_ecue', 30)->nullable();
            $table->string('code_ecue_annexe', 30)->nullable();
            $table->string('intitule_annexe', 200)->nullable();
            $table->decimal('heures_cours', 5, 2)->nullable();
            $table->decimal('heures_td', 5, 2)->nullable();
            $table->decimal('heures_tp', 5, 2)->nullable();
            $table->decimal('heures_autres', 5, 2)->nullable();
            $table->unsignedSmallInteger('credits')->nullable();
            $table->decimal('coefficient', 4, 2)->nullable();
            $table->string('regime', 20)->nullable();
            $table->string('evaluation_statut', 12)->default('absent');
            $table->string('statut_donnees', 12)->default('verifie');
            $table->jsonb('anomalies')->nullable();
            $table->string('source_document', 255)->nullable();
            $table->string('source_section', 255)->nullable();
            $table->timestamps();

            $table->unique(['unite_enseignement_id', 'matiere_id'], 'programme_matieres_unite_matiere_unique');
            $table->unique(['unite_enseignement_id', 'ordre'], 'programme_matieres_unite_ordre_unique');
            $table->index('matiere_id', 'programme_matieres_matiere_id_index');
            $table->index('code_ecue', 'programme_matieres_code_ecue_index');
        });

        DB::statement('ALTER TABLE programme_matieres ADD CONSTRAINT programme_matieres_coefficient_positif CHECK (coefficient > 0)');
        DB::statement('ALTER TABLE programme_matieres ADD CONSTRAINT programme_matieres_heures_positives CHECK (COALESCE(heures_cours, 0) >= 0 AND COALESCE(heures_td, 0) >= 0 AND COALESCE(heures_tp, 0) >= 0 AND COALESCE(heures_autres, 0) >= 0)');
        DB::statement("ALTER TABLE programme_matieres ADD CONSTRAINT programme_matieres_regime_valide CHECK (regime IN ('mixte', 'controle_continu'))");
        DB::statement("ALTER TABLE programme_matieres ADD CONSTRAINT programme_matieres_evaluation_statut_valide CHECK (evaluation_statut IN ('verifie', 'incomplet', 'non_confirme', 'absent'))");
        DB::statement("ALTER TABLE programme_matieres ADD CONSTRAINT programme_matieres_statut_donnees_valide CHECK (statut_donnees IN ('verifie', 'a_confirmer'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_matieres');
    }
};
