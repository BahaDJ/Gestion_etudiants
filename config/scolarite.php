<?php

/*
|--------------------------------------------------------------------------
| Règles de calcul académique
|--------------------------------------------------------------------------
|
| Seuils centralisés utilisés par App\Services\MoyenneService. Ils ne sont
| jamais stockés en base : mention et statut sont toujours calculés.
| Un seuil est inclusif (moyenne >= seuil).
|
*/

return [

    // Nombre de décimales de la moyenne publiée ; mention et statut sont évalués
    // sur la moyenne arrondie à ce nombre de décimales (valeur affichée = valeur évaluée).
    'decimales' => 2,

    'admission' => [
        // Moyenne < seuil : « Ajourné » et aucune mention. Moyenne >= seuil : « Admis ».
        'seuil' => 10,
    ],

    // Une mention n'est attribuée qu'à partir du seuil d'admission.
    // L'ordre n'a pas d'importance : le service trie par seuil décroissant.
    'mentions' => [
        ['seuil' => 16, 'libelle' => 'Très bien'],
        ['seuil' => 14, 'libelle' => 'Bien'],
        ['seuil' => 12, 'libelle' => 'Assez bien'],
        ['seuil' => 10, 'libelle' => 'Passable'],
    ],

    // Cycle de vie des programmes (D17). Provisoire : aucune règle officielle d'approbation n'est connue.
    // false : un administrateur peut activer directement un programme complet (approbateur unique, journalisé).
    // true : l'activation exige le parcours brouillon → en revue → approuvé → actif.
    'programmes' => [
        'revue_obligatoire' => (bool) env('SCOLARITE_REVUE_PROGRAMME_OBLIGATOIRE', false),
    ],

    // Corrections de données sources (D12). Provisoire : aucune règle officielle de séparation des tâches.
    // false : un administrateur peut approuver une correction qu'il a lui-même proposée (journalisé).
    // true : l'approbation ou le rejet exige un autre compte que celui de l'auteur de la proposition.
    'corrections' => [
        'double_validation' => (bool) env('SCOLARITE_CORRECTIONS_DOUBLE_VALIDATION', false),
    ],

];
