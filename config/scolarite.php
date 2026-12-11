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

    // Feuilles et corrections de notes : séparation des tâches FIXE, sans réglage (D-GOV-01) — l'auteur d'une
    // soumission ne l'approuve jamais, le demandeur d'une correction ne la décide jamais.

    // Invitations d'activation des comptes (distinctes de la réinitialisation du mot de passe, auth.passwords).
    // Valeur technique par défaut : 7 jours (le temps de lire un courriel institutionnel), à confirmer par
    // l'établissement ; aucune règle académique n'en dépend.
    'invitations' => [
        'expiration_heures' => (int) env('INVITATION_EXPIRATION_HEURES', 168),
    ],

    // Mot de passe commun des comptes créés par `php artisan demo:populate` (développement uniquement ; jamais versionné).
    'demo' => [
        'mot_de_passe' => env('DEMO_PASSWORD'),
    ],

    // Identité institutionnelle (pages publiques, connexion, courriels). Seules des informations vérifiées
    // figurent ici (logo officiel et documents publiés sur fstsbz.rnu.tn) ; voir docs/DESIGN_SYSTEM.md.
    'etablissement' => [
        'nom' => 'Faculté des Sciences et Techniques de Sidi Bouzid',
        'nom_ar' => 'كلية العلوم و التقنيات بسيدي بوزيد',
        'universite' => 'Université de Kairouan',
        'adresse' => 'Campus universitaire, Cité agricole, 9100 Sidi Bouzid, Tunisie',
        'site_web' => 'https://fstsbz.rnu.tn',
        'plateforme' => 'Gestion des Étudiants et des Notes',
    ],

];
