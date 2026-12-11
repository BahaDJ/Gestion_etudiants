<?php

namespace App\Console\Commands;

use App\Services\ReconciliationComptesService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Bilan des comptes à régulariser ; avec --provisionner, crée les comptes des seules fiches sans compte et sans
 * conflit d'adresse (invitations envoyées). Les conflits restent à résoudre dans Utilisateurs → Régularisation.
 */
#[Signature('comptes:reconcilier {--provisionner : Crée les comptes sûrs et envoie les invitations (sinon : bilan seul)}')]
#[Description('Bilan et régularisation sûre des comptes des étudiants et enseignants existants')]
class ReconcilierComptes extends Command
{
    public function handle(ReconciliationComptesService $reconciliation): int
    {
        $rapport = $reconciliation->rapport();

        $this->table(['Catégorie', 'Nombre', 'Traitement'], [
            ['Étudiants sans compte (adresse libre)', $rapport['etudiants_a_provisionner']->count(), 'automatique avec --provisionner'],
            ['Enseignants actifs sans compte (adresse libre)', $rapport['enseignants_a_provisionner']->count(), 'automatique avec --provisionner'],
            ['Étudiants dont l\'adresse appartient déjà à un compte', $rapport['etudiants_conflit']->count(), 'décision humaine'],
            ['Enseignants dont l\'adresse appartient déjà à un compte', $rapport['enseignants_conflit']->count(), 'décision humaine'],
            ['Comptes étudiant / enseignant sans fiche liée', $rapport['comptes_sans_fiche']->count(), 'décision humaine'],
            ['Fiches liées à un compte sans le rôle attendu', $rapport['fiches_role_manquant']->count(), 'décision humaine'],
            ['Fiches liées à un compte désactivé', $rapport['fiches_compte_desactive']->count(), 'information'],
            ['Comptes actifs jamais activés', $rapport['comptes_non_actives']->count(), 'renvoyer l\'invitation si besoin'],
        ]);

        if (! $this->option('provisionner')) {
            $this->line('Bilan seul : rien n\'a été modifié. Relancez avec --provisionner pour créer les comptes sûrs.');

            return self::SUCCESS;
        }

        $bilan = $reconciliation->provisionnerSurs();
        $this->info("Comptes créés : {$bilan['provisionnes']} · conflits apparus entre-temps : {$bilan['conflits']} · déjà liés : {$bilan['deja_lies']}.");
        $this->line('Vérifiez l\'état d\'envoi des invitations dans Utilisateurs (filtre « Envoi échoué »).');

        return self::SUCCESS;
    }
}
