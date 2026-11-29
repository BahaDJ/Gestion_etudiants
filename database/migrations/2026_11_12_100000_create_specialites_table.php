<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spécialités (parcours). Aucune spécialité n'est créée par cette migration : le nom officiel
 * du parcours n'est pas confirmé (décision D06), les données importées restent donc rattachées
 * à aucune spécialité tant que cette décision n'est pas prise.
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

        Schema::create('specialites', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30);
            $table->string('intitule', 150);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX specialites_code_lower_unique ON specialites (lower(code))');
        DB::statement("ALTER TABLE specialites ADD CONSTRAINT specialites_code_non_vide CHECK (btrim(code) <> '')");
        DB::statement("ALTER TABLE specialites ADD CONSTRAINT specialites_intitule_non_vide CHECK (btrim(intitule) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('specialites');
    }
};
