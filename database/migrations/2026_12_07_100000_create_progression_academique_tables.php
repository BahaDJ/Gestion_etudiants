<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Progression académique : sessions de contrôle (rattrapage) et inscriptions, feuilles de notes de contrôle,
 * capitalisation d'UE avec reconnaissance explicite, groupes d'options et choix, décisions de progression.
 * Les règles (éligibilité, effet du contrôle, capitalisation, crédits, passage) viennent de la version de règles
 * académiques approuvée : aucune valeur n'est fixée ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions_controle', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programme_id')->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('semestre');
            $table->foreignId('regle_academique_id')->constrained('regles_academiques')->restrictOnUpdate()->restrictOnDelete();
            $table->string('libelle', 150);
            $table->date('inscriptions_debut');
            $table->date('inscriptions_fin');
            $table->date('examens_debut')->nullable();
            $table->date('examens_fin')->nullable();
            $table->string('statut', 14)->default('preparation');
            $table->foreignId('creee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamps();

            // Une session de contrôle par programme (donc par année) et par semestre.
            $table->unique(['programme_id', 'semestre'], 'sessions_controle_programme_semestre_unique');
        });

        DB::statement("ALTER TABLE sessions_controle ADD CONSTRAINT sessions_controle_statut_valide CHECK (statut IN ('preparation', 'inscriptions', 'examens', 'cloturee'))");
        DB::statement('ALTER TABLE sessions_controle ADD CONSTRAINT sessions_controle_semestre_valide CHECK (semestre BETWEEN 1 AND 6)');
        DB::statement('ALTER TABLE sessions_controle ADD CONSTRAINT sessions_controle_dates_coherentes CHECK (inscriptions_debut <= inscriptions_fin AND (examens_debut IS NULL OR examens_fin IS NULL OR examens_debut <= examens_fin))');

        Schema::create('inscriptions_controle', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('session_controle_id')->constrained('sessions_controle')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('etudiant_id')->constrained('etudiants')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('programme_matiere_id')->constrained('programme_matieres')->restrictOnUpdate()->restrictOnDelete();
            $table->string('statut', 10)->default('inscrite');
            $table->jsonb('eligibilite');
            $table->text('motif')->nullable();
            $table->foreignId('inscrite_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->foreignId('annulee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('annulee_le')->nullable();
            $table->text('motif_annulation')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE inscriptions_controle ADD CONSTRAINT inscriptions_controle_statut_valide CHECK (statut IN ('inscrite', 'annulee'))");
        DB::statement("CREATE UNIQUE INDEX inscriptions_controle_une_active ON inscriptions_controle (session_controle_id, etudiant_id, programme_matiere_id) WHERE statut = 'inscrite'");

        Schema::table('feuilles_notes', function (Blueprint $table): void {
            // Feuille de la session de contrôle (null : session principale). Même cycle de vie que toute feuille.
            $table->foreignId('session_controle_id')->nullable()->after('programme_matiere_id')->constrained('sessions_controle')->restrictOnUpdate()->restrictOnDelete();
        });

        Schema::create('ue_capitalisees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('etudiant_id')->constrained('etudiants')->restrictOnUpdate()->restrictOnDelete();
            // Contexte d'acquisition (figé) : UE, résultat officiel, programme et année d'origine.
            $table->foreignId('unite_enseignement_id')->constrained('unites_enseignement')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('resultat_academique_id')->constrained('resultats_academiques')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('annee_universitaire_id')->nullable()->constrained('annees_universitaires')->restrictOnUpdate()->restrictOnDelete();
            $table->string('code_ue', 30);
            $table->string('intitule_ue', 255);
            $table->unsignedSmallInteger('credits')->nullable();
            $table->decimal('coefficient', 6, 2)->nullable();
            $table->string('moyenne_exacte', 60);
            $table->decimal('moyenne', 6, 3);
            $table->string('decision', 24);
            // Reconnaissance explicite dans le programme de la nouvelle inscription (jamais déduite).
            $table->foreignId('ue_reconnue_id')->constrained('unites_enseignement')->restrictOnUpdate()->restrictOnDelete();
            $table->string('statut', 10)->default('proposee');
            $table->text('motif');
            $table->foreignId('proposee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->foreignId('decidee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('decidee_le')->nullable();
            $table->text('motif_decision')->nullable();
            $table->foreignId('revoquee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('revoquee_le')->nullable();
            $table->text('motif_revocation')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE ue_capitalisees ADD CONSTRAINT ue_capitalisees_statut_valide CHECK (statut IN ('proposee', 'approuvee', 'rejetee', 'revoquee'))");
        DB::statement('ALTER TABLE ue_capitalisees ADD CONSTRAINT ue_capitalisees_moyenne_entre_0_et_20 CHECK (moyenne >= 0 AND moyenne <= 20)');
        DB::statement('ALTER TABLE ue_capitalisees ADD CONSTRAINT ue_capitalisees_cible_distincte CHECK (ue_reconnue_id <> unite_enseignement_id)');
        // Jamais deux capitalisations en cours ou approuvées pour la même UE d'origine, ni pour la même UE reconnue.
        DB::statement("CREATE UNIQUE INDEX ue_capitalisees_source_unique ON ue_capitalisees (etudiant_id, unite_enseignement_id) WHERE statut IN ('proposee', 'approuvee')");
        DB::statement("CREATE UNIQUE INDEX ue_capitalisees_cible_unique ON ue_capitalisees (etudiant_id, ue_reconnue_id) WHERE statut IN ('proposee', 'approuvee')");

        Schema::create('groupes_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programme_id')->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('semestre');
            $table->string('libelle', 150);
            $table->unsignedSmallInteger('nombre_choix');
            $table->timestamp('choix_debut')->nullable();
            $table->timestamp('choix_fin')->nullable();
            $table->string('statut', 10)->default('brouillon');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE groupes_options ADD CONSTRAINT groupes_options_statut_valide CHECK (statut IN ('brouillon', 'ouvert', 'ferme'))");
        DB::statement('ALTER TABLE groupes_options ADD CONSTRAINT groupes_options_nombre_positif CHECK (nombre_choix >= 1)');
        DB::statement('ALTER TABLE groupes_options ADD CONSTRAINT groupes_options_periode_coherente CHECK (choix_debut IS NULL OR choix_fin IS NULL OR choix_debut < choix_fin)');

        Schema::create('groupe_option_unites', function (Blueprint $table): void {
            $table->foreignId('groupe_option_id')->constrained('groupes_options')->restrictOnUpdate()->cascadeOnDelete();
            // Une UE optionnelle appartient à un seul groupe.
            $table->foreignId('unite_enseignement_id')->unique()->constrained('unites_enseignement')->restrictOnUpdate()->restrictOnDelete();
            $table->primary(['groupe_option_id', 'unite_enseignement_id']);
        });

        Schema::create('choix_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('groupe_option_id')->constrained('groupes_options')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('etudiant_id')->constrained('etudiants')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('unite_enseignement_id')->constrained('unites_enseignement')->restrictOnUpdate()->restrictOnDelete();
            $table->string('statut', 10)->default('soumis');
            $table->foreignId('decide_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('decide_le')->nullable();
            $table->text('motif_decision')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE choix_options ADD CONSTRAINT choix_options_statut_valide CHECK (statut IN ('soumis', 'valide', 'rejete', 'retire', 'annule'))");
        DB::statement("CREATE UNIQUE INDEX choix_options_un_actif ON choix_options (etudiant_id, unite_enseignement_id) WHERE statut IN ('soumis', 'valide')");

        Schema::create('decisions_progression', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('etudiant_id')->constrained('etudiants')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('programme_id')->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->string('statut_evalue', 24);
            $table->string('decision', 14);
            $table->text('motif')->nullable();
            $table->jsonb('evaluation');
            $table->boolean('actif')->default(true);
            $table->foreignId('confirmee_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE decisions_progression ADD CONSTRAINT decisions_progression_decision_valide CHECK (decision IN ('admis', 'redoublement'))");
        DB::statement('CREATE UNIQUE INDEX decisions_progression_une_active ON decisions_progression (etudiant_id, programme_id) WHERE actif');
    }

    public function down(): void
    {
        Schema::dropIfExists('decisions_progression');
        Schema::dropIfExists('choix_options');
        Schema::dropIfExists('groupe_option_unites');
        Schema::dropIfExists('groupes_options');
        Schema::dropIfExists('ue_capitalisees');
        Schema::table('feuilles_notes', fn (Blueprint $table) => $table->dropConstrainedForeignId('session_controle_id'));
        Schema::dropIfExists('inscriptions_controle');
        Schema::dropIfExists('sessions_controle');
    }
};
