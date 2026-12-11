<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cycle de vie des comptes (additive) :
 * - invitations_compte : invitation d'activation d'un compte provisionné, distincte de la réinitialisation du mot
 *   de passe. Seule l'empreinte SHA-256 du jeton est stockée ; au plus une invitation en attente par compte.
 * - users.active_le : date d'activation (définition du mot de passe par invitation, réinitialisation ou première
 *   connexion d'un compte antérieur) ; users.derniere_connexion_le : dernière connexion réussie.
 * - unicité de users.email sans tenir compte de la casse (comme etudiants et enseignants). Refusée explicitement
 *   si des doublons existent : ils doivent être résolus à la main, jamais fusionnés ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Cette migration exige PostgreSQL.');
        }

        $doublons = DB::table('users')->selectRaw('lower(email) AS e')->groupByRaw('lower(email)')->havingRaw('count(*) > 1')->pluck('e');

        if ($doublons->isNotEmpty()) {
            throw new RuntimeException('Adresses e-mail de comptes en double (casse ignorée) : '.$doublons->implode(', ').'. Résolvez-les avant de migrer.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('active_le')->nullable();
            $table->timestamp('derniere_connexion_le')->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');

        Schema::create('invitations_compte', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnUpdate()->cascadeOnDelete();
            $table->char('jeton_hash', 64)->unique();
            $table->timestamp('expire_le');
            $table->timestamp('envoyee_le')->nullable();
            $table->timestamp('echec_envoi_le')->nullable();
            $table->string('erreur_envoi', 120)->nullable();
            $table->timestamp('acceptee_le')->nullable();
            $table->timestamp('revoquee_le')->nullable();
            $table->string('motif_revocation', 255)->nullable();
            $table->foreignId('creee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'id'], 'invitations_compte_user_index');
        });

        DB::statement('CREATE UNIQUE INDEX invitations_compte_une_en_attente ON invitations_compte (user_id) WHERE acceptee_le IS NULL AND revoquee_le IS NULL');
        DB::statement('ALTER TABLE invitations_compte ADD CONSTRAINT invitations_compte_etat_unique CHECK (acceptee_le IS NULL OR revoquee_le IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations_compte');
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['active_le', 'derniere_connexion_le']);
        });
    }
};
