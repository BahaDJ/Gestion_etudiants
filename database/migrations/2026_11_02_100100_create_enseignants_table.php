<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enseignants. Un enseignant peut enseigner plusieurs matières
 * (matieres.enseignant_id) ; il est désactivé (« actif ») plutôt que supprimé.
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

        Schema::create('enseignants', function (Blueprint $table): void {
            $table->id();
            $table->string('nom', 100);
            $table->string('prenom', 100);
            $table->string('email');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX enseignants_email_lower_unique ON enseignants (lower(email))');
        DB::statement("ALTER TABLE enseignants ADD CONSTRAINT enseignants_nom_non_vide CHECK (btrim(nom) <> '')");
        DB::statement("ALTER TABLE enseignants ADD CONSTRAINT enseignants_prenom_non_vide CHECK (btrim(prenom) <> '')");
        DB::statement("ALTER TABLE enseignants ADD CONSTRAINT enseignants_email_non_vide CHECK (btrim(email) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('enseignants');
    }
};
