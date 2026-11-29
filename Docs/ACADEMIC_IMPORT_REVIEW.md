# Rapport de revue — import des fiches matières

> Généré à partir de `database/data/academic/glsi_fiches_matieres.json` avec les mêmes catégories que `ImportRapport` (le rapport officiel est régénéré par `php artisan academic:import --dry-run --report=chemin.md`). Aucune valeur n'a été corrigée : tout ce qui est douteux est signalé ici.

## Compteurs
- Programmes (brouillons, sans spécialité ni année) : 3
- UE : 28
- ECUE (configurations de matière) : 57
- Lignes de pondération importées (vérifiées ou à confirmer) : 91

## 1. Valeurs vérifiées (lues sans ambiguïté)
- UE entièrement vérifiées : 14 / 28
- ECUE entièrement vérifiés : 37 / 57

## 2. Importés mais à confirmer (34 enregistrements)
- UE UEF120 : TOTAL_HEURES_ABSENT
- UE UET110 : au moins un ECUE de l'UE est à confirmer
- UE UET110 / ECUE n°1 (Anglais 1) : PONDERATIONS_AMBIGUES, INTITULE_ANNEXE_DIFFERENT, EVALUATION_INCOMPLET
- UE UET110 / ECUE n°2 (Techniques de communication 1) : PONDERATIONS_AMBIGUES, EVALUATION_INCOMPLET
- UE UEF220 : TOTAL_HEURES_INCOHERENT
- UE UET210 : au moins un ECUE de l'UE est à confirmer
- UE UET210 / ECUE n°1 (Anglais 2) : PONDERATIONS_ABSENTES, EVALUATION_ABSENT
- UE UET210 / ECUE n°2 (Techniques de communication 2) : PONDERATIONS_ABSENTES, EVALUATION_ABSENT
- UE UET210 / ECUE n°3 (Culture et Compétences Numériques) : PONDERATIONS_ABSENTES, EVALUATION_ABSENT
- UE UEF310 : COEFFICIENT_UE_ABSENT
- UE UEF310 / ECUE n°1 (Probabilité et statistique) : COEFFICIENT_ECUE_ABSENT
- UE UEF330 : COEFFICIENT_UE_CONTRADICTOIRE
- UE UET140 : CODE_UE_SEMESTRE_INCOHERENT
- UE UET140 / ECUE n°1 (Anglais 3) : PONDERATIONS_ABSENTES, EVALUATION_ABSENT
- UE UET140 / ECUE n°2 (Gestion d'entreprise) : PONDERATIONS_ABSENTES, EVALUATION_ABSENT
- UE UEO140 : COEFFICIENT_UE_ABSENT, CODE_UE_SEMESTRE_INCOHERENT, UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE, REGIME_ABSENT, TOTAL_HEURES_ABSENT
- UE UEO140 / ECUE n°1 (Techniques d’infographie) : COEFFICIENT_ECUE_ABSENT, PONDERATIONS_ABSENTES, EVALUATION_ABSENT
- UE UEO140 / ECUE n°2 (Frameworks de développement) : COEFFICIENT_ECUE_ABSENT, PONDERATIONS_ABSENTES, EVALUATION_ABSENT
- UE UEF410 : TABLEAU_HORAIRE_ILLISIBLE
- UE UEF410 / ECUE n°1 (Entrepôts de données) : HEURES_TD_TP_ILLISIBLES, CODE_ECUE_DUPLIQUE
- UE UEF410 / ECUE n°2 (Administration des bases de données) : HEURES_TD_TP_ILLISIBLES, CODE_ECUE_TYPOGRAPHIE_SUSPECTE, INTITULE_ANNEXE_DIFFERENT, CODE_ANNEXE_DIFFERENT
- UE UET410 : au moins un ECUE de l'UE est à confirmer
- UE UET410 / ECUE n°1 (Anglais 4) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL, EVALUATION_NON_CONFIRME
- UE UET410 / ECUE n°2 (Droit informatique, protection des données et éthique) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL, EVALUATION_NON_CONFIRME
- UE UET410 / ECUE n°3 (Projet fedéré (methode Agile)) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL, EVALUATION_NON_CONFIRME
- UE UEO410 : COEFFICIENT_UE_ABSENT, UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE, REGIME_ABSENT
- UE UEO410 / ECUE n°1 (Programmation Python Avancée) : COEFFICIENT_ECUE_ABSENT, PONDERATIONS_ABSENTES, CODE_ECUE_DUPLIQUE, EVALUATION_ABSENT
- UE UEO410 / ECUE n°2 (Introduction à l’IoT) : COEFFICIENT_ECUE_ABSENT, PONDERATIONS_ABSENTES, CODE_ECUE_DUPLIQUE, EVALUATION_ABSENT
- UE UEF530 : COEFFICIENT_UE_CONTRADICTOIRE
- UE UET510 : au moins un ECUE de l'UE est à confirmer
- UE UET510 / ECUE n°1 (Anglais 5) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL, CODE_ANNEXE_DIFFERENT, CODE_ECUE_DUPLIQUE, EVALUATION_NON_CONFIRME
- UE UET510 / ECUE n°2 (Entreprenariat) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL, CODE_ANNEXE_DIFFERENT, CODE_ECUE_DUPLIQUE, EVALUATION_NON_CONFIRME
- UE UET510 / ECUE n°3 (Préparation à l'environnement professionnel) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL, CODE_ANNEXE_DIFFERENT, CODE_ECUE_DUPLIQUE, EVALUATION_NON_CONFIRME
- UE UEO510 : COEFFICIENT_UE_ABSENT, CREDITS_ECUE_INCOHERENTS_AVEC_UE, UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE, TOTAL_HEURES_INCOHERENT

## 3. Exclus ou indisponibles
> Rappel : un enregistrement est « à confirmer » dès qu'une valeur académique (heures, crédits, coefficient, pondération) est douteuse ; les anomalies d'identification (intitulés, codes) sont consignées dans les sections 4 à 8 sans changer ce statut.
- Semestre 6 : **absent** des documents, non créé.
- Année universitaire et spécialité : **non fournies**, non créées (programmes en brouillon).
- Pondérations UET110 (40/40/20 ambiguës), UET210, UET140, UEO140, UEO410 : **non importées** (aucune règle calculable).
- Heures TD/TP de UEF410 (tableau illisible) : **NULL**.
- Coefficients absents (UEF310, UEO140, UEO410, UEO510 et leurs ECUE) : **NULL**.
- Règle de choix des unités optionnelles : **non inférée**.
- Aucune ECUE exclue pour homonymie dans une base vide (le cas est signalé à l'exécution si une matière non importée porte le même intitulé).

## 4. Codes dupliqués (11)
- UE UEF410 / ECUE n°1 (Entrepôts de données) : CODE_ECUE_DUPLIQUE
- UE UEO410 / ECUE n°1 (Programmation Python Avancée) : CODE_ECUE_DUPLIQUE
- UE UEO410 / ECUE n°2 (Introduction à l’IoT) : CODE_ECUE_DUPLIQUE
- UE UEF510 / ECUE n°1 (Framework et technologies BigData) : CODE_ECUE_DUPLIQUE
- UE UEF510 / ECUE n°2 (Virtualisation et Cloud) : CODE_ECUE_DUPLIQUE
- UE UET510 / ECUE n°1 (Anglais 5) : CODE_ECUE_DUPLIQUE
- UE UET510 / ECUE n°2 (Entreprenariat) : CODE_ECUE_DUPLIQUE
- UE UET510 / ECUE n°3 (Préparation à l'environnement professionnel) : CODE_ECUE_DUPLIQUE
- UE UEO510 / ECUE n°1 (Analyse de données avec le langage R) : CODE_ECUE_DUPLIQUE
- UE UEO510 / ECUE n°2 (IoT : Applications et Plateformes) : CODE_ECUE_DUPLIQUE
- UE UEO510 / ECUE n°3 (Développement avancé à base d’API) : CODE_ECUE_DUPLIQUE

## 5. Contradictions (33)
- UE UEF110 / ECUE n°1 (Algèbre I) : INTITULE_ANNEXE_DIFFERENT
- UE UEF110 / ECUE n°2 (Analyse I) : INTITULE_ANNEXE_DIFFERENT
- UE UEF120 / ECUE n°1 (Algorithmique et structure de données) : INTITULE_ANNEXE_DIFFERENT
- UE UEF120 / ECUE n°2 (Atelier programmation 1) : INTITULE_ANNEXE_DIFFERENT
- UE UEF130 / ECUE n°1 (Système d'exploitation 1) : INTITULE_ANNEXE_DIFFERENT
- UE UEF140 / ECUE n°2 (Technologies Multimédias) : INTITULE_ANNEXE_DIFFERENT
- UE UET110 / ECUE n°1 (Anglais 1) : INTITULE_ANNEXE_DIFFERENT
- UE UEF220 : TOTAL_HEURES_INCOHERENT
- UE UEF220 / ECUE n°1 (Algoritmique, structure de données et complexité) : INTITULE_ANNEXE_DIFFERENT
- UE UEF230 / ECUE n°2 (Fondements des réseaux) : INTITULE_ANNEXE_DIFFERENT
- UE UEF240 / ECUE n°1 (Fondements des bases de données) : INTITULE_ANNEXE_DIFFERENT
- UE UEF320 / ECUE n°1 (Théorie des langages et des Automates) : INTITULE_ANNEXE_DIFFERENT
- UE UEF320 / ECUE n°2 (Graphes et optimisation) : ANNEXE_TITRE_RECOPIE_D_UNE_AUTRE_ECUE
- UE UEF330 : COEFFICIENT_UE_CONTRADICTOIRE
- UE UET140 : CODE_UE_SEMESTRE_INCOHERENT
- UE UEO140 : CODE_UE_SEMESTRE_INCOHERENT
- UE UEF410 / ECUE n°2 (Administration des bases de données) : INTITULE_ANNEXE_DIFFERENT
- UE UEF410 / ECUE n°2 (Administration des bases de données) : CODE_ANNEXE_DIFFERENT
- UE UET410 / ECUE n°1 (Anglais 4) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL
- UE UET410 / ECUE n°2 (Droit informatique, protection des données et éthique) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL
- UE UET410 / ECUE n°3 (Projet fedéré (methode Agile)) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL
- UE UEF510 / ECUE n°1 (Framework et technologies BigData) : INTITULE_ANNEXE_DIFFERENT
- UE UEF510 / ECUE n°2 (Virtualisation et Cloud) : INTITULE_ANNEXE_DIFFERENT
- UE UEF530 : COEFFICIENT_UE_CONTRADICTOIRE
- UE UET510 / ECUE n°1 (Anglais 5) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL
- UE UET510 / ECUE n°1 (Anglais 5) : CODE_ANNEXE_DIFFERENT
- UE UET510 / ECUE n°2 (Entreprenariat) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL
- UE UET510 / ECUE n°2 (Entreprenariat) : CODE_ANNEXE_DIFFERENT
- UE UET510 / ECUE n°3 (Préparation à l'environnement professionnel) : REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL
- UE UET510 / ECUE n°3 (Préparation à l'environnement professionnel) : CODE_ANNEXE_DIFFERENT
- UE UEO510 : CREDITS_ECUE_INCOHERENTS_AVEC_UE
- UE UEO510 : TOTAL_HEURES_INCOHERENT
- UE UEO510 / ECUE n°3 (Développement avancé à base d’API) : INTITULE_ANNEXE_DIFFERENT

## 6. Informations manquantes (25)
- UE UEF120 : TOTAL_HEURES_ABSENT
- UE UET210 / ECUE n°1 (Anglais 2) : PONDERATIONS_ABSENTES
- UE UET210 / ECUE n°2 (Techniques de communication 2) : PONDERATIONS_ABSENTES
- UE UET210 / ECUE n°3 (Culture et Compétences Numériques) : PONDERATIONS_ABSENTES
- UE UEF310 : COEFFICIENT_UE_ABSENT
- UE UEF310 / ECUE n°1 (Probabilité et statistique) : COEFFICIENT_ECUE_ABSENT
- UE UET140 / ECUE n°1 (Anglais 3) : PONDERATIONS_ABSENTES
- UE UET140 / ECUE n°2 (Gestion d'entreprise) : PONDERATIONS_ABSENTES
- UE UEO140 : COEFFICIENT_UE_ABSENT
- UE UEO140 : UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE
- UE UEO140 : REGIME_ABSENT
- UE UEO140 : TOTAL_HEURES_ABSENT
- UE UEO140 / ECUE n°1 (Techniques d’infographie) : COEFFICIENT_ECUE_ABSENT
- UE UEO140 / ECUE n°1 (Techniques d’infographie) : PONDERATIONS_ABSENTES
- UE UEO140 / ECUE n°2 (Frameworks de développement) : COEFFICIENT_ECUE_ABSENT
- UE UEO140 / ECUE n°2 (Frameworks de développement) : PONDERATIONS_ABSENTES
- UE UEO410 : COEFFICIENT_UE_ABSENT
- UE UEO410 : UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE
- UE UEO410 : REGIME_ABSENT
- UE UEO410 / ECUE n°1 (Programmation Python Avancée) : COEFFICIENT_ECUE_ABSENT
- UE UEO410 / ECUE n°1 (Programmation Python Avancée) : PONDERATIONS_ABSENTES
- UE UEO410 / ECUE n°2 (Introduction à l’IoT) : COEFFICIENT_ECUE_ABSENT
- UE UEO410 / ECUE n°2 (Introduction à l’IoT) : PONDERATIONS_ABSENTES
- UE UEO510 : COEFFICIENT_UE_ABSENT
- UE UEO510 : UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE

## 7. Valeurs illisibles (3)
- UE UEF410 : TABLEAU_HORAIRE_ILLISIBLE
- UE UEF410 / ECUE n°1 (Entrepôts de données) : HEURES_TD_TP_ILLISIBLES
- UE UEF410 / ECUE n°2 (Administration des bases de données) : HEURES_TD_TP_ILLISIBLES

## 8. Ambiguïtés (5)
- UE UET110 / ECUE n°1 (Anglais 1) : PONDERATIONS_AMBIGUES
- UE UET110 / ECUE n°2 (Techniques de communication 1) : PONDERATIONS_AMBIGUES
- UE UEF320 / ECUE n°2 (Graphes et optimisation) : ANNEXE_NON_APPARIEE
- UE UEF410 / ECUE n°2 (Administration des bases de données) : CODE_ECUE_TYPOGRAPHIE_SUSPECTE
- UE UEF420 / ECUE n°2 (Technologies et programmation web) : NUMEROTATION_3_1_DUPLIQUEE

## 9. Divergences entre le fichier source et la base
- Aucune à l'import initial ; elles sont calculées à chaque exécution suivante (mode « création seule » : rien n'est écrasé).
