# Décisions académiques en attente

> Ce document liste ce qui **ne peut pas être décidé par le code**. Chaque « recommandation » est un avis de l'auteur du développement, **pas un fait officiel**. Aucune fonctionnalité dépendant d'une décision ouverte n'a été implémentée de façon spéculative ; les autres parties du module ne sont pas bloquées.

> **2026-12-06** — Le mécanisme de calcul (D02, D03, D04, D05, D07, D08, D11) est en place, **sans aucune valeur supposée** : chaque règle se décide dans une version de règles académiques approuvée. Voir `ACADEMIC_DECISION_REGISTER.md` (politiques retenues, classes de source, approbations requises).

| ID | Sujet | Bloque |
|---|---|---|
| D01 | Année universitaire | Validation d'un programme importé, rattachement de classes, saisie de notes rattachées à un programme, duplication de programme vers une nouvelle année. |
| D02 | Rattachement des types de note aux composantes d'évaluation | Calcul d'une moyenne d'ECUE à partir de notes `Note`  |
| D03 | Formules officielles d'agrégation | Moyenne d'UE, de semestre, annuelle  |
| D04 | Validation académique | Admission, ajournement, statut d'UE/semestre, arrondi officiel (moyenne d'ECUE actuellement non arrondie : 6 décimales exactes). |
| D05 | Mentions | Mentions sur le chemin « programme »  |
| D06 | Identité de la spécialité | Création de la spécialité, validation des programmes importés. |
| D07 | Unités optionnelles | Moyenne de semestre, inscription pédagogique aux options. |
| D08 | Historique d'inscription | Historique de parcours, redoublement, changement de spécialité, contrôle fiable « étudiant ↔ programme à une date ». |
| D09 | Lien Enseignant ↔ User | Droits de lecture enseignant sur ses affectations  |
| D10 | API legacy `/api/matieres` | Migration de contraction  |
| D11 | Notes historiques sans programme | Bulletin unifié, suppression de `notes.matiere_id`. |
| D12 | Validation des corrections de données sources | Passage de `a_confirmer` à `verifie`, calculs sur ces valeurs. |
| D13 | Cases vides d'heures | Totaux horaires par UE/semestre. |
| D14 | Titres et codes d'ECUE : référence | Unicité d'un code ECUE, affichage des bulletins. |
| D15 | Pondérations de contrôle continu des langues | Moyenne de ces 15 ECUE. |
| D16 | Garde-fous SQL non testés | Garantie « en base » de la somme des poids. |
| D17 | Promotion d'un brouillon en programme officiel | Création/validation de programmes par l'API, duplication de programme. |

## D01 — Année universitaire

- **Question exacte** : À quelle année universitaire appartiennent les fiches matières extraites (S1 à S5) ?
- **Pourquoi c'est important** : Un programme valide exige une année ; les notes, affectations et coefficients sont « de l'année ». Choisir une année arbitraire fabriquerait une donnée officielle.
- **Éléments concernés** : `programmes.annee_universitaire_id`, `annees_universitaires`, import, `ProgrammeService::valider`, `NoteService`.
- **Éléments disponibles dans les documents officiels** : Aucune des trois fiches ne mentionne d'année universitaire ; les fiches décrivent des « parcours » de licence sans date.
- **Options possibles** : (a) Une seule année pour les trois niveaux ; (b) une année par niveau (cohortes) ; (c) fiches considérées comme un référentiel multi-années à dupliquer.
- **Recommandation (avis, non officiel)** : (a) ou (c) : conserver les brouillons importés et créer l'année réelle au moment de la validation.
- **Ce qui est bloqué** : Validation d'un programme importé, rattachement de classes, saisie de notes rattachées à un programme, duplication de programme vers une nouvelle année.

## D02 — Rattachement des types de note aux composantes d'évaluation

- **Question exacte** : Comment `DS`, `EXAMEN` et `TP` correspondent-ils à « contrôle continu » et « examen final » ?
- **Pourquoi c'est important** : Les fiches pondèrent des composantes (ex. 30 % / 70 %) ; le projet saisit des types de note. Sans correspondance, aucune moyenne d'ECUE ne peut partir des notes saisies.
- **Éléments concernés** : `MoyenneEcueService` (reçoit déjà une note par composante), futur service de collecte des notes, `TypeNote`.
- **Éléments disponibles dans les documents officiels** : Les tableaux §6.2 ont une colonne « TP et autres » dans le bloc contrôle continu ET dans le bloc examen final ; aucun document ne cite « DS ».
- **Options possibles** : (a) DS → contrôle continu, EXAMEN → examen final, TP → contrôle continu ; (b) idem avec TP → examen final ; (c) composantes distinctes DS/TP/EXAMEN configurables par matière ; (d) moyenne des notes d'un même type avant pondération.
- **Recommandation (avis, non officiel)** : (c), car la fiche distingue déjà plusieurs épreuves par bloc ; à valider avec le service de scolarité.
- **Ce qui est bloqué** : Calcul d'une moyenne d'ECUE à partir de notes `Note` ; aucun code n'a été écrit pour ce rattachement.

## D03 — Formules officielles d'agrégation

- **Question exacte** : Quelles sont les formules officielles de moyenne d'UE, de semestre et annuelle ?
- **Pourquoi c'est important** : Les coefficients d'ECUE et d'UE existent dans les fiches mais aucune formule n'est écrite.
- **Éléments concernés** : Futurs services de moyenne d'UE / semestre / année ; `config/scolarite.php`.
- **Éléments disponibles dans les documents officiels** : §6.2 annonce des « coefficients des ECUE » et un « coefficient de l'UE au sein du parcours » ; aucune formule, aucune règle de crédits.
- **Options possibles** : (a) UE = moyenne des ECUE pondérée par les coefficients d'ECUE, semestre = moyenne des UE pondérée par les coefficients d'UE ; (b) pondération par les crédits.
- **Recommandation (avis, non officiel)** : (a), hypothèse la plus cohérente avec §6.2 mais **non confirmée** : ne pas l'implémenter avant confirmation.
- **Ce qui est bloqué** : Moyenne d'UE, de semestre, annuelle ; toute décision d'admission.

## D04 — Validation académique

- **Question exacte** : Quels sont les seuils de validation, règles de compensation, de rattrapage et de traitement des notes manquantes ?
- **Pourquoi c'est important** : Détermine si une UE est validée, si un semestre est acquis et comment une note absente est traitée.
- **Éléments concernés** : Futurs services de validation ; `MoyenneEcueService` (une note manquante rend aujourd'hui le résultat indisponible, jamais 0).
- **Éléments disponibles dans les documents officiels** : Absent des trois fiches. Le seuil 10 de `config/scolarite.php` provient du cahier des charges de l'équipe.
- **Options possibles** : (a) seuil 10 sur l'UE, sans compensation ; (b) compensation intra-semestre ; (c) règle de l'établissement.
- **Recommandation (avis, non officiel)** : Obtenir le règlement des études de l'ISI Mahdia ; ne rien déduire.
- **Ce qui est bloqué** : Admission, ajournement, statut d'UE/semestre, arrondi officiel (moyenne d'ECUE actuellement non arrondie : 6 décimales exactes).

## D05 — Mentions

- **Question exacte** : Les seuils de mention du cahier des charges (10/12/14/16) sont-ils officiels ?
- **Pourquoi c'est important** : Une mention erronée est visible par l'étudiant.
- **Éléments concernés** : `MoyenneService` (legacy, inchangé), `config/scolarite.php`.
- **Éléments disponibles dans les documents officiels** : Les fiches ne contiennent aucune mention de résultat (« Mention » = mention du diplôme *Computer Science*). Le sujet 2 liste passable/assez bien/bien/très bien sans seuils.
- **Options possibles** : (a) conserver les seuils du projet comme valeurs par défaut non officielles ; (b) les aligner sur le règlement de l'établissement.
- **Recommandation (avis, non officiel)** : (b) ; en attendant, ne pas présenter la mention comme officielle.
- **Ce qui est bloqué** : Mentions sur le chemin « programme » ; le chemin legacy continue de fonctionner.

## D06 — Identité de la spécialité

- **Question exacte** : Quel est le nom officiel de la spécialité, et L1/L2 sont-ils communs à plusieurs parcours ?
- **Pourquoi c'est important** : Détermine les lignes de `specialites` et le nombre de programmes par niveau.
- **Éléments concernés** : `specialites`, `programmes` (unicité spécialité × année × niveau), import.
- **Éléments disponibles dans les documents officiels** : Fiches : « Licence Computer Science, Parcours : Génie Logiciel et Système d'information » ; fiche S1-S2 intitulée « Tronc commun » ; énoncé : « Sciences Informatiques — Génie Logiciel » ; seeder : « Licence Systèmes d'Information ».
- **Options possibles** : (a) une spécialité GLSI ; (b) « Tronc commun » L1 partagé + spécialités en L2/L3 ; (c) autre libellé officiel.
- **Recommandation (avis, non officiel)** : Aucune ; le libellé exact des fiches est conservé dans `programmes.intitule_source` sans créer de spécialité.
- **Ce qui est bloqué** : Création de la spécialité, validation des programmes importés.

## D07 — Unités optionnelles

- **Question exacte** : Comment l'étudiant choisit-il ses unités optionnelles (UEO140, UEO410, UEO510) ?
- **Pourquoi c'est important** : Affecte crédits, moyenne de semestre et ECUE à prendre en compte.
- **Éléments concernés** : `unites_enseignement.optionnelle`, futur modèle de choix d'option, calculs d'UE/semestre.
- **Éléments disponibles dans les documents officiels** : UEO510 : 3 ECUE × 3 crédits = 9 pour une UE de 6 crédits ; totaux horaires = 2 ECUE sur 3 ; UEO140/UEO410 : coefficients et pondérations vides ; aucune règle de choix.
- **Options possibles** : (a) choisir 2 ECUE sur 3 ; (b) choisir 1 UE parmi plusieurs UEO du semestre ; (c) autre.
- **Recommandation (avis, non officiel)** : Aucune sans règle écrite.
- **Ce qui est bloqué** : Moyenne de semestre, inscription pédagogique aux options.

## D08 — Historique d'inscription

- **Question exacte** : Faut-il une table `inscriptions` ? Quelles sont les règles de passage et de redoublement ?
- **Pourquoi c'est important** : Aujourd'hui `etudiants.classe_id` est la seule appartenance : un changement de classe écrase l'historique. Les notes saisies avec `programme_matiere_id` conservent leur contexte, mais on ne sait plus dans quel programme l'étudiant était inscrit à telle date.
- **Éléments concernés** : `etudiants`, `classes`, `NoteService::verifierContexte`, futur `inscriptions`.
- **Éléments disponibles dans les documents officiels** : Rien dans les fiches. Le contexte actuel est déduit de la classe actuelle (`classes.programme_id`).
- **Options possibles** : (a) pas de table, classe actuelle = contexte ; (b) `inscriptions(etudiant_id, programme_id, classe_id, date_debut, date_fin, statut)` avec une inscription active par étudiant ; (c) (b) + `resultat` (admis, redoublant, exclu).
- **Recommandation (avis, non officiel)** : (b) dès que l'établissement veut conserver l'historique de ses étudiants ; schéma proposé, non implémenté.
- **Ce qui est bloqué** : Historique de parcours, redoublement, changement de spécialité, contrôle fiable « étudiant ↔ programme à une date ».

## D09 — Lien Enseignant ↔ User

- **Question exacte** : Les enseignants doivent-ils avoir un compte lié à leur fiche enseignant ?
- **Pourquoi c'est important** : Sans lien, impossible d'autoriser « un enseignant voit ses affectations ».
- **Éléments concernés** : `enseignants`, `users`, `AffectationEnseignantPolicy`, `ProgrammePolicy`.
- **Éléments disponibles dans les documents officiels** : Aucun champ commun aujourd'hui entre `users` et `enseignants`.
- **Options possibles** : (a) administrateurs seuls (comportement actuel) ; (b) `enseignants.user_id` nullable unique ; (c) rapprochement par e-mail.
- **Recommandation (avis, non officiel)** : (b) si les enseignants doivent se connecter.
- **Ce qui est bloqué** : Droits de lecture enseignant sur ses affectations ; saisie de notes par l'enseignant.

## D10 — API legacy `/api/matieres`

- **Question exacte** : Quand `enseignant_id` et `coefficient` peuvent-ils être dépréciés puis supprimés ?
- **Pourquoi c'est important** : L'API les exige encore à la création ; les matières officielles les ont à null.
- **Éléments concernés** : `Matiere`, `StoreMatiereRequest`, `MatiereResource`, 53 tests, migration de contraction (non écrite).
- **Éléments disponibles dans les documents officiels** : Colonnes conservées et nullables ; réponses JSON compatibles (`coefficient` et `enseignant` valent null pour une matière officielle).
- **Options possibles** : (a) conserver indéfiniment ; (b) déprécier une version puis retirer après archivage ; (c) retirer immédiatement.
- **Recommandation (avis, non officiel)** : (b) : archiver `(matiere_id, enseignant_id, coefficient)` avant toute suppression.
- **Ce qui est bloqué** : Migration de contraction ; réécriture du module Matière autour de `programme_matieres`.

## D11 — Notes historiques sans programme

- **Question exacte** : Comment afficher et exploiter les notes antérieures sans `programme_matiere_id` ?
- **Pourquoi c'est important** : Les anciennes notes n'ont aucun coefficient ni pondération « de l'époque ».
- **Éléments concernés** : `notes`, `MoyenneService` (legacy), futur bulletin.
- **Éléments disponibles dans les documents officiels** : Aucune. Aucun rattachement automatique n'a été fait.
- **Options possibles** : (a) conserver le chemin legacy (moyenne arithmétique) en le signalant ; (b) rattachement manuel assisté ; (c) archivage.
- **Recommandation (avis, non officiel)** : (a) + (b) au cas par cas.
- **Ce qui est bloqué** : Bulletin unifié, suppression de `notes.matiere_id`.

## D12 — Validation des corrections de données sources

- **Question exacte** : Qui peut valider officiellement la correction d'une donnée contradictoire ou illisible ?
- **Pourquoi c'est important** : Les anomalies sont conservées, pas corrigées ; il faut une autorité et une trace.
- **Éléments concernés** : `statut_donnees`, `anomalies`, futur workflow de revue.
- **Éléments disponibles dans les documents officiels** : Voir `docs/ACADEMIC_IMPORT_REVIEW.md` (UEF330, UEF530, UEO510, UEF410, titres/codes ECUE, etc.).
- **Options possibles** : (a) responsable de scolarité ; (b) responsable de parcours ; (c) comité pédagogique.
- **Recommandation (avis, non officiel)** : (a) ou (b), avec une action « confirmer cette valeur » journalisée.
- **Ce qui est bloqué** : Passage de `a_confirmer` à `verifie`, calculs sur ces valeurs.
- **État (2026-12-05)** : le mécanisme technique est implémenté (voir `ACADEMIC_WORKFLOWS.md`), avec une autorité **provisoire** (administration académique). La question de l'autorité officielle reste ouverte.

## D13 — Cases vides d'heures

- **Question exacte** : Une case d'heures vide dans un tableau lisible signifie-t-elle 0 ?
- **Pourquoi c'est important** : Les heures sont importées à NULL quand la case est vide ; une somme d'heures doit savoir quoi faire de NULL.
- **Éléments concernés** : `programme_matieres.heures_*`, futurs totaux horaires.
- **Éléments disponibles dans les documents officiels** : Les fiches ne notent jamais « 0 » ; les totaux de lignes lisibles sont cohérents avec des cases vides = 0 (hors anomalies relevées).
- **Options possibles** : (a) vide = 0 ; (b) vide = non applicable (NULL).
- **Recommandation (avis, non officiel)** : (a) pour les totaux, mais à confirmer ; le stockage reste NULL.
- **Ce qui est bloqué** : Totaux horaires par UE/semestre.

## D14 — Titres et codes d'ECUE : référence

- **Question exacte** : Du tableau §3.1 ou de l'annexe, lequel fait foi pour l'intitulé et le code d'un ECUE ?
- **Pourquoi c'est important** : Les deux diffèrent (ex. « Virtualisation et Cloud » / « Cloud et Virtualisation » ; `ECUET511` / `ECUEF511` ; `ECUEF4112` / `ECUEF412`).
- **Éléments concernés** : `matieres.intitule`, `programme_matieres.code_ecue`, `code_ecue_annexe`, `intitule_annexe`.
- **Éléments disponibles dans les documents officiels** : Les deux versions sont conservées ; l'intitulé de la matière est celui de §3.1 (espacement normalisé seulement) ; les codes ECUE sont dupliqués entre UE.
- **Options possibles** : (a) §3.1 fait foi ; (b) l'annexe fait foi ; (c) saisie manuelle par la scolarité.
- **Recommandation (avis, non officiel)** : (c), avec correction d'intitulé tracée.
- **Ce qui est bloqué** : Unicité d'un code ECUE, affichage des bulletins.

## D15 — Pondérations de contrôle continu des langues

- **Question exacte** : Comment lire les pourcentages 40/40/20 d'UET110 et les cases sans pourcentage d'UET210/UET140 ? Que faire du conflit régime « contrôle continu » / « examen final » à 20/80 (UET410, UET510) ?
- **Pourquoi c'est important** : Ces ECUE n'ont pas de règle d'évaluation exploitable.
- **Éléments concernés** : `regles_evaluation`, `programme_matieres.evaluation_statut`.
- **Éléments disponibles dans les documents officiels** : UET110 : 40 %/40 %/20 % dans les colonnes de type d'épreuve ; UET210 et UET140 : croix sans pourcentage ; UET410/UET510 : 20/80 déclarés alors que le régime est « contrôle continu ».
- **Options possibles** : (a) régime fait foi (pas d'examen final) ; (b) pourcentages font foi.
- **Recommandation (avis, non officiel)** : À trancher avec la scolarité ; en attendant `incomplet`, `absent` ou `non_confirme` (jamais calculables).
- **Ce qui est bloqué** : Moyenne de ces 15 ECUE.

## D16 — Garde-fous SQL non testés

- **Question exacte** : Autoriser l'ajout d'un déclencheur différé « somme des poids = 100 » et activer `btree_gist` sur toutes les bases ?
- **Pourquoi c'est important** : La somme est garantie par le service et revérifiée à chaque calcul, mais pas par la base ; le chevauchement n'est garanti en base que si `btree_gist` est installable.
- **Éléments concernés** : Migrations `regles_evaluation`, `affectations_enseignants`.
- **Éléments disponibles dans les documents officiels** : L'extension est activée à la migration si possible (sinon repli applicatif) ; aucun accès à PostgreSQL pour valider un déclencheur lors de ce travail.
- **Options possibles** : (a) conserver ainsi ; (b) ajouter le déclencheur après essai sur une base de test.
- **Recommandation (avis, non officiel)** : (b), sur base de test, avec exécution de la suite complète.
- **Ce qui est bloqué** : Garantie « en base » de la somme des poids.

## D17 — Promotion d'un brouillon en programme officiel

- **Question exacte** : Quel est le workflow qui fait passer un programme importé de « brouillon » à « valide » (puis « archive ») ?
- **Pourquoi c'est important** : Aucune API d'écriture de programme n'a été exposée tant que D01, D06 et D12 sont ouvertes.
- **Éléments concernés** : `ProgrammeService::valider`, futures routes d'écriture.
- **Éléments disponibles dans les documents officiels** : Le service existe et est testé ; aucune route ni écran ne l'appelle.
- **Options possibles** : (a) action administrateur unique ; (b) double validation.
- **Recommandation (avis, non officiel)** : (a) avec journal d'audit.
- **Ce qui est bloqué** : Création/validation de programmes par l'API, duplication de programme.
