<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Corrections de données sources (D12), additive. Une correction vise un champ d'une liste fermée, sur une UE
 * ou un ECUE (deux clés étrangères typées plutôt qu'une référence polymorphe, plus « cible_type »). Les lignes
 * ne sont jamais supprimées : valeur constatée, valeur proposée, décision, application et conflit restent
 * consultables. Si l'UE ou l'ECUE est supprimé par l'éditeur de brouillon, la clé passe à NULL (SET NULL) et
 * « cible_libelle » garde la trace de l'élément visé ; une correction encore ouverte ne peut alors plus être
 * appliquée (conflit). Les comptes sont « SET NULL » à la suppression, comme le journal d'audit.
 */
return new class extends Migration
{
    private const CHAMPS_UE = ['code', 'intitule', 'semestre', 'credits', 'coefficient', 'regime'];

    private const CHAMPS_ECUE = ['code_ecue', 'heures_cours', 'heures_td', 'heures_tp', 'heures_autres', 'credits', 'coefficient', 'regime'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Cette migration exige PostgreSQL (index partiels et contraintes CHECK).');
        }

        Schema::create('corrections_donnees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programme_id')->constrained('programmes')->restrictOnUpdate()->restrictOnDelete();
            $table->string('cible_type', 5);
            $table->foreignId('unite_enseignement_id')->nullable()->constrained('unites_enseignement')->restrictOnUpdate()->nullOnDelete();
            $table->foreignId('programme_matiere_id')->nullable()->constrained('programme_matieres')->restrictOnUpdate()->nullOnDelete();
            $table->string('cible_libelle', 255);
            $table->string('champ', 30);
            $table->string('anomalie', 60)->nullable();
            $table->text('valeur_initiale')->nullable();
            $table->text('valeur_proposee')->nullable();
            $table->text('motif');
            $table->string('reference_source', 255)->nullable();
            $table->string('statut', 12)->default('proposee');
            $table->foreignId('propose_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->foreignId('revise_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('decide_le')->nullable();
            $table->text('motif_decision')->nullable();
            $table->foreignId('applique_par')->nullable()->constrained('users')->restrictOnUpdate()->nullOnDelete();
            $table->timestamp('applique_le')->nullable();
            $table->text('motif_conflit')->nullable();
            $table->timestamps();

            $table->index(['statut', 'id'], 'corrections_donnees_statut_index');
            $table->index('programme_id', 'corrections_donnees_programme_index');
            $table->index('unite_enseignement_id', 'corrections_donnees_unite_index');
            $table->index('programme_matiere_id', 'corrections_donnees_ecue_index');
        });

        $ue = "'".implode("', '", self::CHAMPS_UE)."'";
        $ecue = "'".implode("', '", self::CHAMPS_ECUE)."'";

        // Au plus une cible, du type déclaré (zéro seulement après suppression de l'élément visé).
        DB::statement("ALTER TABLE corrections_donnees ADD CONSTRAINT corrections_donnees_cible_coherente CHECK ((cible_type = 'unite' AND programme_matiere_id IS NULL) OR (cible_type = 'ecue' AND unite_enseignement_id IS NULL))");
        DB::statement("ALTER TABLE corrections_donnees ADD CONSTRAINT corrections_donnees_champ_autorise CHECK ((cible_type = 'unite' AND champ IN ({$ue})) OR (cible_type = 'ecue' AND champ IN ({$ecue})))");
        DB::statement("ALTER TABLE corrections_donnees ADD CONSTRAINT corrections_donnees_statut_valide CHECK (statut IN ('proposee', 'en_revue', 'approuvee', 'rejetee', 'appliquee', 'annulee', 'conflit'))");
        DB::statement("ALTER TABLE corrections_donnees ADD CONSTRAINT corrections_donnees_motif_non_vide CHECK (btrim(motif) <> '')");
        DB::statement("ALTER TABLE corrections_donnees ADD CONSTRAINT corrections_donnees_rejet_motive CHECK (statut <> 'rejetee' OR btrim(COALESCE(motif_decision, '')) <> '')");
        DB::statement("ALTER TABLE corrections_donnees ADD CONSTRAINT corrections_donnees_decision_datee CHECK (statut NOT IN ('approuvee', 'rejetee', 'appliquee') OR decide_le IS NOT NULL)");
        DB::statement("ALTER TABLE corrections_donnees ADD CONSTRAINT corrections_donnees_application_datee CHECK (statut <> 'appliquee' OR applique_le IS NOT NULL)");
        DB::statement("ALTER TABLE corrections_donnees ADD CONSTRAINT corrections_donnees_conflit_motive CHECK (statut <> 'conflit' OR btrim(COALESCE(motif_conflit, '')) <> '')");

        // Une seule correction ouverte par champ d'un enregistrement : deux propositions concurrentes ne peuvent pas coexister.
        DB::statement("CREATE UNIQUE INDEX corrections_donnees_ue_ouverte_unique ON corrections_donnees (unite_enseignement_id, champ) WHERE unite_enseignement_id IS NOT NULL AND statut IN ('proposee', 'en_revue', 'approuvee')");
        DB::statement("CREATE UNIQUE INDEX corrections_donnees_ecue_ouverte_unique ON corrections_donnees (programme_matiere_id, champ) WHERE programme_matiere_id IS NOT NULL AND statut IN ('proposee', 'en_revue', 'approuvee')");
    }

    public function down(): void
    {
        Schema::dropIfExists('corrections_donnees');
    }
};
