<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provenance (D12), additive : instantané des valeurs écrites par l'import officiel, au moment de la création
 * de l'UE ou de l'ECUE. Écrit uniquement par ImportProgrammeOfficielService, jamais modifié ensuite (ni par
 * l'éditeur de brouillon ni par une correction). NULL : élément créé à la main, ou importé avant cette
 * migration (aucune valeur n'est reconstituée après coup).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unites_enseignement', function (Blueprint $table): void {
            $table->jsonb('valeurs_importees')->nullable();
        });

        Schema::table('programme_matieres', function (Blueprint $table): void {
            $table->jsonb('valeurs_importees')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('programme_matieres', function (Blueprint $table): void {
            $table->dropColumn('valeurs_importees');
        });

        Schema::table('unites_enseignement', function (Blueprint $table): void {
            $table->dropColumn('valeurs_importees');
        });
    }
};
