<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moteur de calcul académique.
 *
 * - regles_academiques : versions de règles par année universitaire (brouillon → approuvée → retirée). Une version
 *   approuvée est immuable ; au plus une version approuvée par année. Un paramètre absent = règle non décidée.
 * - resultats_academiques : résultats officiels figés (une ligne active par étudiant, programme et période), avec la
 *   valeur exacte, la valeur publiée arrondie, le détail complet du calcul et la version de règles utilisée.
 *   Un recalcul crée une nouvelle ligne et désactive l'ancienne (conservée).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regles_academiques', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('annee_universitaire_id')->constrained('annees_universitaires')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('libelle', 150);
            $table->string('statut', 12)->default('brouillon');
            $table->jsonb('parametres');
            $table->text('source')->nullable();
            $table->foreignId('creee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->date('applicable_du')->nullable();
            $table->date('applicable_au')->nullable();
            $table->foreignId('soumise_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('soumise_le')->nullable();
            $table->text('motif_renvoi')->nullable();
            $table->foreignId('approuvee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('approuvee_le')->nullable();
            $table->timestamps();

            $table->unique(['annee_universitaire_id', 'version'], 'regles_academiques_annee_version_unique');
        });

        DB::statement("ALTER TABLE regles_academiques ADD CONSTRAINT regles_academiques_statut_valide CHECK (statut IN ('brouillon', 'soumise', 'approuvee', 'retiree'))");
        DB::statement('ALTER TABLE regles_academiques ADD CONSTRAINT regles_academiques_periode_coherente CHECK (applicable_du IS NULL OR applicable_au IS NULL OR applicable_du <= applicable_au)');
        DB::statement("ALTER TABLE regles_academiques ADD CONSTRAINT regles_academiques_libelle_non_vide CHECK (btrim(libelle) <> '')");
        DB::statement("ALTER TABLE regles_academiques ADD CONSTRAINT regles_academiques_parametres_objet CHECK (jsonb_typeof(parametres) = 'object')");
        DB::statement("CREATE UNIQUE INDEX regles_academiques_une_approuvee ON regles_academiques (annee_universitaire_id) WHERE statut = 'approuvee'");

        Schema::create('resultats_academiques', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('etudiant_id')->constrained('etudiants')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('programme_id')->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->string('periode', 6);
            // Session principale ou de contrôle : le résultat de la session principale reste conservé après le contrôle.
            $table->string('session', 10)->default('principale');
            $table->foreignId('regle_academique_id')->constrained('regles_academiques')->restrictOnUpdate()->restrictOnDelete();
            $table->string('statut_calcul', 16);
            $table->string('decision', 24);
            $table->string('moyenne_exacte', 60)->nullable();
            $table->decimal('moyenne', 6, 3)->nullable();
            $table->jsonb('detail');
            $table->boolean('actif')->default(true);
            $table->boolean('a_recalculer')->default(false);
            $table->text('motif_recalcul')->nullable();
            $table->foreignId('remplace_id')->nullable()->constrained('resultats_academiques')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('figee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('figee_le');
            $table->timestamps();

            $table->index(['programme_id', 'periode'], 'resultats_academiques_programme_periode_index');
            $table->index('etudiant_id', 'resultats_academiques_etudiant_index');
        });

        DB::statement("ALTER TABLE resultats_academiques ADD CONSTRAINT resultats_academiques_periode_valide CHECK (periode IN ('S1', 'S2', 'S3', 'S4', 'S5', 'S6', 'ANNEE'))");
        DB::statement("ALTER TABLE resultats_academiques ADD CONSTRAINT resultats_academiques_session_valide CHECK (session IN ('principale', 'controle'))");
        DB::statement("ALTER TABLE resultats_academiques ADD CONSTRAINT resultats_academiques_statut_valide CHECK (statut_calcul IN ('calcule', 'incomplet', 'non_evalue', 'non_calculable'))");
        DB::statement("ALTER TABLE resultats_academiques ADD CONSTRAINT resultats_academiques_moyenne_coherente CHECK ((statut_calcul = 'calcule') = (moyenne_exacte IS NOT NULL) AND (moyenne_exacte IS NULL) = (moyenne IS NULL))");
        DB::statement('ALTER TABLE resultats_academiques ADD CONSTRAINT resultats_academiques_moyenne_entre_0_et_20 CHECK (moyenne IS NULL OR (moyenne >= 0 AND moyenne <= 20))');
        // Un seul résultat actif par étudiant, programme et période : un double figeage ne crée jamais de doublon.
        DB::statement('CREATE UNIQUE INDEX resultats_academiques_un_actif ON resultats_academiques (etudiant_id, programme_id, periode, session) WHERE actif');
    }

    public function down(): void
    {
        Schema::dropIfExists('resultats_academiques');
        Schema::dropIfExists('regles_academiques');
    }
};
