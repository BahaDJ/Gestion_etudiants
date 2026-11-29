<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expansion (non destructive) de « matieres » : une matière devient l'identité réutilisable d'un
 * ECUE. Les colonnes historiques « coefficient » et « enseignant_id » sont CONSERVÉES mais deviennent
 * nullables, afin qu'une matière issue des fiches officielles puisse exister sans coefficient global
 * ni enseignant permanent. L'API historique continue d'exiger ces deux champs (Form Requests inchangées).
 * La contraction (suppression des colonnes) n'est volontairement pas réalisée ici.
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

        Schema::table('matieres', function (Blueprint $table): void {
            $table->string('code', 30)->nullable();
            $table->text('description')->nullable();
            $table->boolean('actif')->default(true);
            // Identifiant stable de l'import officiel (jamais le code ECUE seul, qui n'est pas unique).
            $table->string('import_key', 80)->nullable()->unique();
        });

        DB::statement('ALTER TABLE matieres ALTER COLUMN coefficient DROP NOT NULL');
        DB::statement('ALTER TABLE matieres ALTER COLUMN enseignant_id DROP NOT NULL');
        DB::statement("ALTER TABLE matieres ADD CONSTRAINT matieres_code_non_vide CHECK (code IS NULL OR btrim(code) <> '')");
    }

    public function down(): void
    {
        if (DB::table('matieres')->whereNull('coefficient')->orWhereNull('enseignant_id')->exists()) {
            throw new RuntimeException(
                'Retour arrière impossible : des matières sans coefficient ou sans enseignant existent (matières issues des fiches officielles).'
            );
        }

        DB::statement('ALTER TABLE matieres DROP CONSTRAINT IF EXISTS matieres_code_non_vide');
        DB::statement('ALTER TABLE matieres ALTER COLUMN coefficient SET NOT NULL');
        DB::statement('ALTER TABLE matieres ALTER COLUMN enseignant_id SET NOT NULL');

        Schema::table('matieres', function (Blueprint $table): void {
            $table->dropUnique(['import_key']);
            $table->dropColumn(['code', 'description', 'actif', 'import_key']);
        });
    }
};
