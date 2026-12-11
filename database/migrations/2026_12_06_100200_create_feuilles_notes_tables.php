<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cycle de vie des notes. Une feuille de notes = une évaluation (ex. « DS 1 ») d'une matière de programme ;
 * ses saisies sont la copie de travail de l'enseignant. Seule la publication écrit les notes officielles
 * (table notes, feuille_notes_id renseigné) : un brouillon n'atteint jamais les moyennes ni l'étudiant.
 * Les corrections après publication sont des demandes tracées (valeur d'origine conservée).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feuilles_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programme_matiere_id')->constrained('programme_matieres')->restrictOnUpdate()->restrictOnDelete();
            $table->string('type', 10);
            $table->string('libelle', 100);
            $table->string('statut', 20)->default('brouillon');
            $table->foreignId('creee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->foreignId('soumise_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('soumise_le')->nullable();
            $table->foreignId('revue_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->foreignId('approuvee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('approuvee_le')->nullable();
            $table->foreignId('publiee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('publiee_le')->nullable();
            $table->foreignId('verrouillee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('verrouillee_le')->nullable();
            $table->text('motif_renvoi')->nullable();
            $table->timestamps();

            $table->index(['programme_matiere_id', 'statut'], 'feuilles_notes_pm_statut_index');
            $table->index('statut', 'feuilles_notes_statut_index');
        });

        DB::statement("ALTER TABLE feuilles_notes ADD CONSTRAINT feuilles_notes_type_valide CHECK (type IN ('DS', 'EXAMEN', 'TP'))");
        DB::statement("ALTER TABLE feuilles_notes ADD CONSTRAINT feuilles_notes_statut_valide CHECK (statut IN ('brouillon', 'soumise', 'en_revue', 'approuvee', 'publiee', 'verrouillee'))");
        DB::statement("ALTER TABLE feuilles_notes ADD CONSTRAINT feuilles_notes_libelle_non_vide CHECK (btrim(libelle) <> '')");
        DB::statement('CREATE UNIQUE INDEX feuilles_notes_libelle_unique ON feuilles_notes (programme_matiere_id, type, lower(libelle))');

        Schema::create('saisies_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feuille_notes_id')->constrained('feuilles_notes')->restrictOnUpdate()->cascadeOnDelete();
            $table->foreignId('etudiant_id')->constrained('etudiants')->restrictOnUpdate()->restrictOnDelete();
            $table->string('statut', 10);
            $table->decimal('valeur', 4, 2)->nullable();
            $table->timestamps();

            $table->unique(['feuille_notes_id', 'etudiant_id'], 'saisies_notes_feuille_etudiant_unique');
            $table->index('etudiant_id', 'saisies_notes_etudiant_id_index');
        });

        DB::statement("ALTER TABLE saisies_notes ADD CONSTRAINT saisies_notes_statut_valide CHECK (statut IN ('note', 'absent', 'dispense'))");
        // Une note porte une valeur sur 20 ; « absent » et « dispensé » n'en portent jamais (ce n'est pas un zéro).
        DB::statement("ALTER TABLE saisies_notes ADD CONSTRAINT saisies_notes_valeur_coherente CHECK ((statut = 'note') = (valeur IS NOT NULL))");
        DB::statement('ALTER TABLE saisies_notes ADD CONSTRAINT saisies_notes_valeur_entre_0_et_20 CHECK (valeur IS NULL OR (valeur >= 0 AND valeur <= 20))');

        Schema::table('notes', function (Blueprint $table): void {
            $table->foreignId('feuille_notes_id')->nullable()->constrained('feuilles_notes')->restrictOnUpdate()->restrictOnDelete();
        });
        // Une seule note officielle par étudiant et par feuille publiée.
        DB::statement('CREATE UNIQUE INDEX notes_feuille_etudiant_unique ON notes (feuille_notes_id, etudiant_id) WHERE feuille_notes_id IS NOT NULL');

        Schema::create('corrections_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('saisie_note_id')->constrained('saisies_notes')->restrictOnUpdate()->restrictOnDelete();
            $table->string('statut_avant', 10);
            $table->decimal('valeur_avant', 4, 2)->nullable();
            $table->string('statut_propose', 10);
            $table->decimal('valeur_proposee', 4, 2)->nullable();
            $table->text('motif');
            $table->foreignId('demandee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->string('statut', 12)->default('en_attente');
            $table->foreignId('decidee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('decidee_le')->nullable();
            $table->text('motif_decision')->nullable();
            $table->timestamps();

            $table->index('saisie_note_id', 'corrections_notes_saisie_index');
        });

        DB::statement("ALTER TABLE corrections_notes ADD CONSTRAINT corrections_notes_statut_valide CHECK (statut IN ('en_attente', 'approuvee', 'rejetee'))");
        DB::statement("ALTER TABLE corrections_notes ADD CONSTRAINT corrections_notes_statuts_saisie_valides CHECK (statut_avant IN ('note', 'absent', 'dispense') AND statut_propose IN ('note', 'absent', 'dispense'))");
        DB::statement("ALTER TABLE corrections_notes ADD CONSTRAINT corrections_notes_valeurs_coherentes CHECK ((statut_avant = 'note') = (valeur_avant IS NOT NULL) AND (statut_propose = 'note') = (valeur_proposee IS NOT NULL))");
        DB::statement('ALTER TABLE corrections_notes ADD CONSTRAINT corrections_notes_valeur_entre_0_et_20 CHECK (valeur_proposee IS NULL OR (valeur_proposee >= 0 AND valeur_proposee <= 20))');
        DB::statement("ALTER TABLE corrections_notes ADD CONSTRAINT corrections_notes_motif_non_vide CHECK (btrim(motif) <> '')");
        // Au plus une demande en attente par saisie.
        DB::statement("CREATE UNIQUE INDEX corrections_notes_une_en_attente ON corrections_notes (saisie_note_id) WHERE statut = 'en_attente'");
    }

    public function down(): void
    {
        Schema::dropIfExists('corrections_notes');
        DB::statement('DROP INDEX IF EXISTS notes_feuille_etudiant_unique');
        Schema::table('notes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('feuille_notes_id');
        });
        Schema::dropIfExists('saisies_notes');
        Schema::dropIfExists('feuilles_notes');
    }
};
