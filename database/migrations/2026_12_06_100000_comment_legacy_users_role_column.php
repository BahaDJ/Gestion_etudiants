<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Commentaire PostgreSQL (visible dans pgAdmin) sur la colonne historique users.role : sa modification
 * directe ne change aucun droit. Métadonnée seule : ni donnée ni contrainte modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("COMMENT ON COLUMN users.role IS 'HISTORIQUE, gelée et jamais lue par l''application : la modifier ne change aucun droit. Les rôles effectifs sont dans user_roles (page Utilisateurs).'");
        DB::statement("COMMENT ON TABLE user_roles IS 'Rôles effectifs des comptes (seule source des permissions). Un compte peut en cumuler plusieurs.'");
    }

    public function down(): void
    {
        DB::statement('COMMENT ON COLUMN users.role IS NULL');
        DB::statement('COMMENT ON TABLE user_roles IS NULL');
    }
};
