<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Étudiants. L'identifiant unique est la clé primaire « id ».
 * L'e-mail est unique sans tenir compte de la casse. Une classe contenant des
 * étudiants ne peut pas être supprimée (RESTRICT).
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

        Schema::create('etudiants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classe_id')
                ->constrained('classes')
                ->restrictOnUpdate()
                ->restrictOnDelete();
            $table->string('nom', 100);
            $table->string('prenom', 100);
            $table->string('email');
            $table->timestamps();

            // Liste d'une classe triée par nom ; sert aussi à la vérification de la FK.
            $table->index(['classe_id', 'nom', 'prenom'], 'etudiants_classe_nom_prenom_index');
        });

        DB::statement('CREATE UNIQUE INDEX etudiants_email_lower_unique ON etudiants (lower(email))');
        DB::statement("ALTER TABLE etudiants ADD CONSTRAINT etudiants_nom_non_vide CHECK (btrim(nom) <> '')");
        DB::statement("ALTER TABLE etudiants ADD CONSTRAINT etudiants_prenom_non_vide CHECK (btrim(prenom) <> '')");
        DB::statement("ALTER TABLE etudiants ADD CONSTRAINT etudiants_email_non_vide CHECK (btrim(email) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('etudiants');
    }
};
