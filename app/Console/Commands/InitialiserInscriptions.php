<?php

namespace App\Console\Commands;

use App\Models\AnneeUniversitaire;
use App\Services\InscriptionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Crée l'inscription active des étudiants existants dans leur classe courante (D08). L'année est
 * toujours fournie explicitement : aucune année n'est devinée.
 */
#[Signature('academic:inscriptions:initialiser {--annee= : Libellé de l\'année universitaire (AAAA-AAAA)} {--dry-run : N\'écrit rien, affiche le bilan}')]
#[Description('Initialise l\'historique d\'inscription des étudiants sans inscription active')]
class InitialiserInscriptions extends Command
{
    public function handle(InscriptionService $inscriptions): int
    {
        $libelle = (string) $this->option('annee');
        $annee = AnneeUniversitaire::query()->where('libelle', $libelle)->first();

        if ($annee === null) {
            $this->error("Année universitaire « {$libelle} » introuvable : créez-la ou passez --annee=AAAA-AAAA.");

            return self::FAILURE;
        }

        $simulation = (bool) $this->option('dry-run');
        $bilan = $inscriptions->initialiser($annee, $simulation);

        $this->info(($simulation ? '[simulation] ' : '')."Inscriptions créées : {$bilan['creees']} ; ignorées : ".count($bilan['ignorees']).'.');

        foreach ($bilan['ignorees'] as $ignoree) {
            $this->warn("Étudiant {$ignoree['etudiant_id']} : {$ignoree['raison']}");
        }

        return self::SUCCESS;
    }
}
