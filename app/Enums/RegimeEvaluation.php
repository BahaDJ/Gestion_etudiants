<?php

namespace App\Enums;

/**
 * Régime d'examen déclaré par une fiche (§6.1) : « mixte » ou « contrôle continu ».
 */
enum RegimeEvaluation: string
{
    case Mixte = 'mixte';
    case ControleContinu = 'controle_continu';
}
