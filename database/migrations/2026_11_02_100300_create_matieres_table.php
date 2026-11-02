<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Matières. Chaque matière a un enseignant (N matières → 1 enseignant).
 * L'intitulé est unique sans tenir compte de la casse ; le coefficient est
 * strictement positif.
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

        Schema::create('matieres', function (Blueprint $table): void {
            $table->id();
            $table->string('intitule', 150);
            $table->decimal('coefficient', 4, 2);
            $table->foreignId('enseignant_id')
                ->constrained('enseignants')
                ->restrictOnUpdate()
                ->restrictOnDelete();
            $table->timestamps();

            $table->index('enseignant_id', 'matieres_enseignant_id_index');
        });

        DB::statement('CREATE UNIQUE INDEX matieres_intitule_lower_unique ON matieres (lower(intitule))');
        DB::statement("ALTER TABLE matieres ADD CONSTRAINT matieres_intitule_non_vide CHECK (btrim(intitule) <> '')");
        DB::statement('ALTER TABLE matieres ADD CONSTRAINT matieres_coefficient_positif CHECK (coefficient > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('matieres');
    }
};
