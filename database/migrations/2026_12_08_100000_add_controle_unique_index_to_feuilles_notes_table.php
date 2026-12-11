<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Corrective (2026-12-08) : une seule feuille de contrôle par élément et par session de contrôle. Additive : un
 * index unique partiel, sans modification de données. Échoue (sans rien changer) si des doublons existent déjà —
 * à vérifier avant exécution (voir docs/IMPLEMENTATION_ROADMAP.md, préparation des migrations).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX feuilles_notes_controle_unique ON feuilles_notes (session_controle_id, programme_matiere_id) WHERE session_controle_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS feuilles_notes_controle_unique');
    }
};
