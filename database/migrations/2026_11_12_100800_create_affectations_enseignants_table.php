<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Affectations d'enseignants à une configuration de matière, avec période (date_fin NULL = en cours).
 * Les affectations ne sont jamais écrasées : un remplacement clôture l'ancienne et en crée une nouvelle.
 *
 * Anti-chevauchement : si l'extension btree_gist est installable, une contrainte d'exclusion
 * l'impose en base. Sinon, AffectationEnseignantService garantit la règle (transaction + verrou sur la
 * configuration de matière), ce qui reste exposé à une écriture SQL directe hors application.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException(
                'Les migrations du domaine scolarité exigent PostgreSQL (index d\'unicité insensibles à la casse et contraintes CHECK).'
            );
        }

        Schema::create('affectations_enseignants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programme_matiere_id')
                ->constrained('programme_matieres')->restrictOnUpdate()->restrictOnDelete();
            $table->foreignId('enseignant_id')
                ->constrained('enseignants')->restrictOnUpdate()->restrictOnDelete();
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->timestamps();

            $table->index(['programme_matiere_id', 'date_debut'], 'affectations_enseignants_matiere_debut_index');
            $table->index(['enseignant_id', 'date_debut'], 'affectations_enseignants_enseignant_debut_index');
        });

        DB::statement('ALTER TABLE affectations_enseignants ADD CONSTRAINT affectations_enseignants_dates_valides CHECK (date_fin IS NULL OR date_fin >= date_debut)');

        if ($this->extensionBtreeGistDisponible()) {
            DB::statement("ALTER TABLE affectations_enseignants ADD CONSTRAINT affectations_enseignants_sans_chevauchement EXCLUDE USING gist (programme_matiere_id WITH =, daterange(date_debut, date_fin, '[]') WITH &&)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('affectations_enseignants');
    }

    /**
     * Tente d'activer btree_gist dans un SAVEPOINT (la migration s'exécute dans une transaction) :
     * un échec (droits insuffisants, extension absente) ne doit pas faire échouer la migration.
     */
    private function extensionBtreeGistDisponible(): bool
    {
        try {
            DB::transaction(function (): void {
                DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
            });
        } catch (Throwable) {
            return false;
        }

        return DB::selectOne("SELECT 1 AS present FROM pg_extension WHERE extname = 'btree_gist'") !== null;
    }
};
