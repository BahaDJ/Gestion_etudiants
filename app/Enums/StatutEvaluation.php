<?php

namespace App\Enums;

/**
 * Statut de la configuration d'évaluation d'une matière. Seul « Vérifié » (avec un total de 100)
 * autorise le calcul d'une moyenne d'ECUE.
 *
 * - Verifie      : pondérations lues sans ambiguïté, total exactement 100.
 * - Incomplet    : pondérations partiellement lisibles ou impossibles à rattacher à une composante.
 * - NonConfirme  : pondérations complètes mais contredites par une autre mention de la fiche.
 * - Absent       : aucune pondération dans la fiche.
 */
enum StatutEvaluation: string
{
    case Verifie = 'verifie';
    case Incomplet = 'incomplet';
    case NonConfirme = 'non_confirme';
    case Absent = 'absent';
}
