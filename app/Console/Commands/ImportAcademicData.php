<?php

namespace App\Console\Commands;

use App\Services\Import\ImportProgrammeOfficielService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Import idempotent des fiches matières officielles. Mode « création seule » : relancer la commande ne
 * duplique rien et ne modifie aucune donnée existante ; les divergences éventuelles sont signalées.
 * Ne touche jamais aux migrations, aux comptes ni à la configuration de la base.
 */
#[Signature('academic:import {--dry-run : Simule l\'import (aucune écriture conservée)} {--file= : Fichier de données JSON alternatif} {--report= : Écrit le rapport de revue Markdown dans ce fichier}')]
#[Description('Importe les UE et ECUE des fiches matières officielles en programmes « brouillon » (idempotent)')]
class ImportAcademicData extends Command
{
    public function handle(): int
    {
        $fichier = $this->option('file');
        $service = new ImportProgrammeOfficielService(is_string($fichier) && $fichier !== '' ? $fichier : null);

        try {
            $rapport = $service->importer((bool) $this->option('dry-run'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($rapport->simulation ? 'Simulation terminée (rien n\'a été écrit).' : 'Import terminé.');
        $this->table(['Compteur', 'Valeur'], collect($rapport->compteurs)->map(fn (int $valeur, string $nom): array => [$nom, $valeur])->values()->all());
        $this->line('À confirmer : '.count($rapport->aConfirmer).' | Exclus : '.count($rapport->exclus).' | Divergences : '.count($rapport->divergences));

        $chemin = $this->option('report');

        if (is_string($chemin) && $chemin !== '') {
            file_put_contents($chemin, $rapport->toMarkdown());
            $this->line("Rapport écrit : {$chemin}");
        }

        return self::SUCCESS;
    }
}
