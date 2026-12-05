<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D08 : historique d'inscription. etudiants.classe_id reste la classe courante (compatibilité) ;
 * le contexte académique daté est porté par les inscriptions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('etudiant_id')->constrained('etudiants')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('annee_universitaire_id')->constrained('annees_universitaires')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnUpdate()->restrictOnDelete();
            // Programme de la classe figé à l'inscription (null si la classe n'en avait pas).
            $table->foreignId('programme_id')->nullable()->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->string('statut', 12)->default('active');
            $table->string('motif', 255)->nullable();
            $table->timestamps();
            $table->index(['etudiant_id', 'date_debut'], 'inscriptions_etudiant_debut_index');
            $table->index(['classe_id', 'statut'], 'inscriptions_classe_statut_index');
            $table->index('annee_universitaire_id', 'inscriptions_annee_index');
            $table->index('programme_id', 'inscriptions_programme_index');
        });

        DB::statement("ALTER TABLE inscriptions ADD CONSTRAINT inscriptions_statut_valide CHECK (statut IN ('active', 'terminee', 'transferee', 'annulee'))");
        DB::statement('ALTER TABLE inscriptions ADD CONSTRAINT inscriptions_dates_valides CHECK (date_fin IS NULL OR date_fin >= date_debut)');
        DB::statement("ALTER TABLE inscriptions ADD CONSTRAINT inscriptions_active_sans_fin CHECK ((statut = 'active') = (date_fin IS NULL))");
        // Au plus une inscription active par étudiant, garanti par la base.
        DB::statement("CREATE UNIQUE INDEX inscriptions_une_active_par_etudiant ON inscriptions (etudiant_id) WHERE statut = 'active'");

        Schema::table('notes', function (Blueprint $table): void {
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->restrictOnUpdate()->restrictOnDelete();
            $table->index('inscription_id', 'notes_inscription_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inscription_id');
        });

        Schema::dropIfExists('inscriptions');
    }
};
