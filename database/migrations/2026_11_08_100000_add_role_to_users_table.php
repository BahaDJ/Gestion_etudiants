<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rôle applicatif des comptes. Non destructif : les comptes existants reçoivent
 * le rôle de moindre privilège (« etudiant ») ; aucun compte n'est promu automatiquement.
 * Les administrateurs sont créés avec « php artisan user:create-admin ».
 * Les valeurs sont figées ici (et non lues depuis l'enum PHP) pour que la migration reste stable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 20)->default('etudiant');
            $table->index('role', 'users_role_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_valide CHECK (role IN ('admin', 'enseignant', 'etudiant'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_valide');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_role_index');
            $table->dropColumn('role');
        });
    }
};
