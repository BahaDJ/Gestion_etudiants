<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Types de composantes d'évaluation (valeurs contrôlées). Une table plutôt qu'une contrainte CHECK
 * pour pouvoir ajouter un type sans migration de schéma. Les deux composantes insérées sont celles
 * qui figurent dans les fiches matières (« contrôle continu » et « examen final »).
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

        Schema::create('composantes_evaluation', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('libelle', 100);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE composantes_evaluation ADD CONSTRAINT composantes_evaluation_code_non_vide CHECK (btrim(code) <> '')");

        $maintenant = now();
        DB::table('composantes_evaluation')->insert([
            ['code' => 'CONTROLE_CONTINU', 'libelle' => 'Contrôle continu', 'actif' => true, 'created_at' => $maintenant, 'updated_at' => $maintenant],
            ['code' => 'EXAMEN_FINAL', 'libelle' => 'Examen final', 'actif' => true, 'created_at' => $maintenant, 'updated_at' => $maintenant],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('composantes_evaluation');
    }
};
