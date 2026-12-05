<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles multiples par compte (RBAC) et périmètre des coordinateurs. Migration additive :
 * - user_roles reçoit une copie des rôles existants (admin → super_admin + admin_academique,
 *   enseignant → enseignant, etudiant → etudiant) : aucun compte ne perd ni ne gagne de droit ;
 * - users.role est conservé tel quel (gelé, plus lu par l'application) ; sa suppression est une
 *   migration destructive distincte, soumise à autorisation explicite ;
 * - users.actif permet la désactivation sans suppression.
 * Les valeurs sont figées ici (et non lues depuis l'enum) pour que la migration reste stable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Cette migration exige PostgreSQL.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('actif')->default(true);
        });

        Schema::create('user_roles', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->restrictOnUpdate()->cascadeOnDelete();
            $table->string('role', 30);
            $table->foreignId('attribue_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'role']);
            $table->index('role', 'user_roles_role_index');
        });

        DB::statement("ALTER TABLE user_roles ADD CONSTRAINT user_roles_role_valide CHECK (role IN ('super_admin', 'admin_academique', 'scolarite', 'coordinateur', 'enseignant', 'etudiant'))");

        Schema::create('programme_coordinateurs', function (Blueprint $table): void {
            $table->foreignId('programme_id')->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnUpdate()->cascadeOnDelete();
            $table->foreignId('attribue_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['programme_id', 'user_id']);
            $table->index('user_id', 'programme_coordinateurs_user_index');
        });

        DB::statement(<<<'SQL'
            INSERT INTO user_roles (user_id, role)
            SELECT id, 'super_admin' FROM users WHERE role = 'admin'
            UNION ALL SELECT id, 'admin_academique' FROM users WHERE role = 'admin'
            UNION ALL SELECT id, 'enseignant' FROM users WHERE role = 'enseignant'
            UNION ALL SELECT id, 'etudiant' FROM users WHERE role = 'etudiant'
            SQL);
    }

    public function down(): void
    {
        // users.role n'a jamais été modifié : le retour arrière ne perd aucune affectation d'origine.
        Schema::dropIfExists('programme_coordinateurs');
        Schema::dropIfExists('user_roles');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('actif');
        });
    }
};
