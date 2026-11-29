<?php

namespace App\Enums;

/**
 * « Vérifié » : valeurs lues sans ambiguïté dans un document source. « À confirmer » : au moins une
 * valeur est contradictoire, ambiguë, illisible ou manquante (voir la colonne « anomalies »).
 */
enum StatutDonnees: string
{
    case Verifie = 'verifie';
    case AConfirmer = 'a_confirmer';
}
