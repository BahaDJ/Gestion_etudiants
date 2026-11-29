<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unités d'enseignement (UE) d'un programme. Crédits et coefficient sont NULL lorsqu'ils ne sont
 * pas connus (jamais 0). « statut_donnees » et « anomalies » conservent la trace des valeurs à confirmer.
 * La compatibilité semestre / niveau du programme est contrôlée par le service (contrainte inter-tables).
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

        Schema::create('unites_enseignement', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programme_id')
                ->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('intitule', 150);
            $table->unsignedSmallInteger('semestre');
            $table->unsignedSmallInteger('credits')->nullable();
            $table->decimal('coefficient', 4, 2)->nullable();
            $table->boolean('optionnelle')->default(false);
            $table->string('regime', 20)->nullable();
            $table->string('statut_donnees', 12)->default('verifie');
            $table->jsonb('anomalies')->nullable();
            $table->string('source_document', 255)->nullable();
            $table->string('source_section', 255)->nullable();
            $table->timestamps();

            $table->unique(['programme_id', 'code'], 'unites_enseignement_programme_code_unique');
            $table->index(['programme_id', 'semestre'], 'unites_enseignement_programme_semestre_index');
        });

        DB::statement("ALTER TABLE unites_enseignement ADD CONSTRAINT unites_enseignement_code_non_vide CHECK (btrim(code) <> '')");
        DB::statement("ALTER TABLE unites_enseignement ADD CONSTRAINT unites_enseignement_intitule_non_vide CHECK (btrim(intitule) <> '')");
        DB::statement('ALTER TABLE unites_enseignement ADD CONSTRAINT unites_enseignement_semestre_valide CHECK (semestre BETWEEN 1 AND 6)');
        DB::statement('ALTER TABLE unites_enseignement ADD CONSTRAINT unites_enseignement_coefficient_positif CHECK (coefficient > 0)');
        DB::statement("ALTER TABLE unites_enseignement ADD CONSTRAINT unites_enseignement_regime_valide CHECK (regime IN ('mixte', 'controle_continu'))");
        DB::statement("ALTER TABLE unites_enseignement ADD CONSTRAINT unites_enseignement_statut_donnees_valide CHECK (statut_donnees IN ('verifie', 'a_confirmer'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('unites_enseignement');
    }
};
