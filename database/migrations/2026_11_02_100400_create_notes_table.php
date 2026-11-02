<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notes. Plusieurs notes par (étudiant, matière) sont autorisées (hypothèse H3
 * du cahier des charges) : aucune contrainte d'unicité sur ce couple.
 * Les types autorisés sont figés ici (et non lus depuis l'enum PHP) afin que la
 * migration reste stable dans le temps ; un test vérifie la cohérence avec TypeNote.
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

        Schema::create('notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('etudiant_id')
                ->constrained('etudiants')
                ->restrictOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('matiere_id')
                ->constrained('matieres')
                ->restrictOnUpdate()
                ->restrictOnDelete();
            $table->decimal('valeur', 4, 2);
            $table->string('type', 10);
            $table->timestamps();

            // Notes d'un étudiant, avec ou sans filtre par matière ; moyennes.
            $table->index(['etudiant_id', 'matiere_id'], 'notes_etudiant_matiere_index');
            // Notes d'une matière ; vérification de la FK à la suppression d'une matière.
            $table->index('matiere_id', 'notes_matiere_id_index');
        });

        DB::statement('ALTER TABLE notes ADD CONSTRAINT notes_valeur_entre_0_et_20 CHECK (valeur >= 0 AND valeur <= 20)');
        DB::statement("ALTER TABLE notes ADD CONSTRAINT notes_type_valide CHECK (type IN ('DS', 'EXAMEN', 'TP'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
