<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Classes (groupes d'étudiants).
 *
 * Le code est unique sans tenir compte de la casse ; une classe n'est jamais
 * supprimée tant qu'elle contient des étudiants (voir etudiants.classe_id) et
 * peut être désactivée via « actif ».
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

        Schema::create('classes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30);
            $table->string('nom', 100);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX classes_code_lower_unique ON classes (lower(code))');
        DB::statement("ALTER TABLE classes ADD CONSTRAINT classes_code_non_vide CHECK (btrim(code) <> '')");
        DB::statement("ALTER TABLE classes ADD CONSTRAINT classes_nom_non_vide CHECK (btrim(nom) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};
