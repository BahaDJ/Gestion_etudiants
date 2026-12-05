# Résolution des décisions D01–D17

> Date : 2026-12-04. Source des questions : `docs/ACADEMIC_SUBJECTS_PENDING_DECISIONS.md`. Chaque « état actuel » a été vérifié dans le code et sur la base PostgreSQL 18.6 de test, pas seulement dans la documentation.
>
> **Règle directrice.** Une décision *technique* (structure, sécurité, workflow, traçabilité) est prise et implémentée. Une règle *académique* (seuils, formules, compensation, mentions, correspondances d'épreuves, choix d'options) n'est **jamais inventée** : l'application fournit le mécanisme de configuration, la règle reste **provisoire** et ne peut produire aucun résultat officiel tant qu'elle n'est pas approuvée.

Classifications : **APPROVED_TECHNICAL** (décision d'ingénierie, implémentable) · **PROVISIONAL_ACADEMIC** (proposition opérationnelle en attente d'approbation) · **REQUIRES_OFFICIAL_CONFIRMATION** (ne peut devenir officielle sans source) · **IMPLEMENTED** (implémenté et testé) · **BLOCKED**.

## Synthèse

| ID | Sujet | Classification | État |
|---|---|---|---|
| D01 | Année universitaire | APPROVED_TECHNICAL | **IMPLEMENTED** (rattachement à la validation, duplication vers une année) |
| D02 | Types de note ↔ composantes | PROVISIONAL_ACADEMIC + REQUIRES_OFFICIAL_CONFIRMATION | Infrastructure planifiée (jalon 6) ; aucun calcul activé |
| D03 | Formules d'agrégation | REQUIRES_OFFICIAL_CONFIRMATION | Infrastructure planifiée (jalon 6) ; aucune formule activée |
| D04 | Validation académique | REQUIRES_OFFICIAL_CONFIRMATION | Infrastructure planifiée (jalon 6) ; « note manquante ≠ 0 » déjà garanti |
| D05 | Mentions | PROVISIONAL_ACADEMIC | Comportement legacy conservé et affiché « indicatif » |
| D06 | Identité de la spécialité | REQUIRES_OFFICIAL_CONFIRMATION (libellés) / APPROVED_TECHNICAL (structure) | Structure existante suffisante ; aucune spécialité créée automatiquement |
| D07 | Unités optionnelles | PROVISIONAL_ACADEMIC | Modèle planifié (jalon 6) ; aucune règle de choix appliquée |
| D08 | Historique d'inscription | APPROVED_TECHNICAL | **IMPLEMENTED** (table `inscriptions`) |
| D09 | Lien Enseignant ↔ User | APPROVED_TECHNICAL | **IMPLEMENTED** (`enseignants.user_id`, isolation) |
| D10 | API legacy `/api/matieres` | APPROVED_TECHNICAL | **IMPLEMENTED** (stratégie de dépréciation documentée, aucune suppression) |
| D11 | Notes historiques sans programme | APPROVED_TECHNICAL | Comportement sûr existant conservé ; réconciliation planifiée (jalon 7) |
| D12 | Corrections de données sources | APPROVED_TECHNICAL (mécanisme) / REQUIRES_OFFICIAL_CONFIRMATION (autorité) | **IMPLEMENTED** (mécanisme, 2026-12-05) : détection des anomalies, proposition → revue → approbation / rejet → application, conflits, provenance ; autorité provisoire |
| D13 | Heures vides | APPROVED_TECHNICAL | Stockage NULL conservé (existant) ; totaux « incomplets » planifiés |
| D14 | Titres et codes d'ECUE | APPROVED_TECHNICAL | Valeurs sources conservées (existant) ; unicité par portée (existant) |
| D15 | Pondérations des langues | PROVISIONAL_ACADEMIC | **IMPLEMENTED** côté sûreté : ECUE non calculables tant que non vérifiées (existant, vérifié) |
| D16 | Garde-fous SQL | APPROVED_TECHNICAL | `btree_gist` vérifié en base ; déclencheur différé de somme des poids planifié avec test PostgreSQL |
| D17 | Cycle de vie d'un programme | APPROVED_TECHNICAL (workflow) / PROVISIONAL_ACADEMIC (autorité d'approbation) | **IMPLEMENTED** (états, transitions, journal) |

Le détail d'implémentation et l'état réel de chaque jalon sont tenus à jour dans `docs/IMPLEMENTATION_ROADMAP.md`.

---

## D01 — Année universitaire

- **Question** : à quelle année appartiennent les fiches importées ?
- **État actuel** : table `annees_universitaires` (libellé `AAAA-AAAA`, `date_debut`, `date_fin`, CHECK `date_fin > date_debut`) ; `programmes.annee_universitaire_id` nullable ; CHECK « un programme `valide` a une spécialité et une année » ; `ProgrammeService::valider` le revérifie.
- **Éléments disponibles** : aucune fiche ne mentionne d'année.
- **Décision** : les programmes importés restent des **modèles sans année** (brouillons). L'année est choisie explicitement par l'administration au moment de l'approbation. Une **duplication** crée un nouveau programme brouillon indépendant, rattaché à l'année cible, copiant UE, ECUE et règles d'évaluation ; l'original n'est jamais modifié. Aucune année n'est attribuée automatiquement.
- **Raisonnement** : c'est l'usage réel — une maquette de formation est reconduite d'année en année, chaque reconduction pouvant évoluer sans altérer les résultats passés.
- **Conséquences techniques / base** : `ProgrammeService::dupliquer` (copie UE, ECUE, règles ; `programmes.programme_source_id` garde la provenance) ; refus si un programme existe déjà pour (spécialité, année, niveau) — unicité existante ; année cible active exigée (`DupliquerProgrammeRequest`). Une inscription refuse une classe dont le programme appartient à une autre année.
- **Sécurité** : action réservée aux administrateurs, journalisée.
- **Migration** : aucune.
- **Autorisation académique requise** : non (structure) ; le choix de l'année d'un programme réel relève de l'administration, dans l'application.
- **État** : IMPLEMENTED.

## D02 — Types de note et composantes d'évaluation

- **Question** : comment DS / EXAMEN / TP alimentent « contrôle continu » / « examen final » ?
- **État actuel** : composantes `CONTROLE_CONTINU`, `EXAMEN_FINAL` ; `regles_evaluation` (poids, total 100 exigé pour `verifie`) ; `MoyenneEcueService` reçoit une note par composante et n'est appelé par aucune saisie de note.
- **Éléments disponibles** : colonne « TP et autres » présente dans les deux blocs ; « DS » absent des fiches.
- **Décision** : table de **correspondance configurable** `(programme_matiere ou défaut global, type de note → composante, mode d'agrégation intra-composante)`, avec statut `provisoire | approuve` et version. Aucune correspondance n'est pré-remplie ; sans correspondance approuvée, aucune moyenne d'ECUE n'est produite à partir des notes.
- **Conséquences** : nouvelle table et service de collecte (jalon 6) ; `MoyenneEcueService` inchangé.
- **Autorisation académique requise** : **oui** pour toute correspondance.
- **État** : PROVISIONAL_ACADEMIC — mécanisme planifié, rien d'activé.

## D03 — Formules d'agrégation

- **Question** : formules officielles de moyenne d'UE, de semestre, annuelle.
- **État actuel** : aucune ; seule la moyenne générale *legacy* (pondérée par `matieres.coefficient`) existe, affichée comme indicative.
- **Décision** : moteur à **stratégies** (moyenne pondérée par coefficient, par crédits…) sélectionnées par un **règlement académique versionné** (`reglements_academiques` : version, paramètres, statut `provisoire | approuve | actif`, dates). Un résultat calculé enregistre la version du règlement utilisée (reproductibilité). Un règlement non `actif` ne produit que des **simulations** marquées comme telles.
- **Autorisation académique requise** : **oui** pour activer un règlement.
- **État** : REQUIRES_OFFICIAL_CONFIRMATION — infrastructure planifiée (jalon 6).

## D04 — Validation académique

- **Question** : seuils, compensation, rattrapage, notes manquantes, arrondi.
- **État actuel** : seuil 10 de `config/scolarite.php` (issu du cahier des charges de l'équipe, non officiel) pour le chemin legacy ; `MoyenneEcueService` : note manquante ⇒ résultat indisponible (jamais 0) ; aucun arrondi officiel.
- **Décision** : paramètres de validation portés par le règlement versionné (D03) ; statuts de résultat distincts `simulation | officiel` ; note manquante = **indisponible** à tous les niveaux (invariant technique, non configurable). Le seuil 10 reste la valeur legacy du chemin « matières », affichée comme indicative.
- **Autorisation académique requise** : **oui**.
- **État** : REQUIRES_OFFICIAL_CONFIRMATION — invariant « manquant ≠ 0 » déjà en place ; moteur planifié.

## D05 — Mentions

- **État actuel** : seuils 10/12/14/16 de `config/scolarite.php`, libellé « (indicative) » à l'écran.
- **Décision** : conserver le comportement legacy ; à terme, seuils portés par le règlement versionné (D03) ; jamais présentés comme officiels avant approbation.
- **Autorisation académique requise** : oui.
- **État** : PROVISIONAL_ACADEMIC — comportement existant conservé.

## D06 — Identité de la spécialité

- **État actuel** : `specialites` (code unique insensible à la casse) ; `programmes.intitule_source` conserve le libellé exact des fiches ; aucune spécialité créée par l'import.
- **Éléments disponibles** : quatre libellés différents (fiches, « Tronc commun », énoncé, seeder).
- **Décision** : la structure (spécialité optionnelle sur un brouillon, obligatoire à l'approbation ; tronc commun possible = programme L1 d'une spécialité « tronc commun » créée par l'administration) suffit. La spécialité est **créée manuellement** par un administrateur ; le libellé source reste conservé pour traçabilité.
- **Autorisation académique requise** : oui pour le libellé officiel.
- **État** : structure APPROVED_TECHNICAL (existante) ; libellés REQUIRES_OFFICIAL_CONFIRMATION.

## D07 — Unités optionnelles

- **État actuel** : `unites_enseignement.optionnelle` ; aucune règle de choix.
- **Décision** : modèle générique `groupes_options` (programme, semestre, règle : « k ECUE parmi n » ou « 1 UE parmi n », statut provisoire/approuvé) et `choix_options` (inscription, élément choisi, date, statut). La règle applicable à UEO140/410/510 n'est pas décidée.
- **Autorisation académique requise** : oui.
- **État** : PROVISIONAL_ACADEMIC — planifié (jalon 6).

## D08 — Historique d'inscription

- **Question** : faut-il une table `inscriptions` ?
- **État actuel (avant)** : `etudiants.classe_id` seul ; un changement de classe écrasait le contexte.
- **Décision** : table `inscriptions (etudiant, annee_universitaire, classe, programme, date_debut, date_fin, statut, motif)`, statut `active | terminee | transferee | annulee` ; **au plus une inscription active par étudiant** (index unique partiel PostgreSQL) ; une seule inscription non annulée par (étudiant, année, classe). Le programme est figé à l'inscription (copie du programme de la classe à cette date). Changer la classe d'un étudiant inscrit clôt l'inscription active (`transferee`) et en ouvre une nouvelle dans la même année, dans une transaction. `etudiants.classe_id` reste la **classe courante** (compatibilité). Les nouvelles notes sont rattachées à l'inscription active (`notes.inscription_id`, nullable). Aucune règle de passage/redoublement automatique : un redoublement = une nouvelle inscription créée par l'administration.
- **Données existantes** : **aucune inscription n'est inventée**. Une commande `academic:inscriptions:initialiser --annee=AAAA-AAAA` (avec `--dry-run`) crée les inscriptions des étudiants existants pour l'année explicitement fournie par l'administration.
- **Sécurité** : écriture réservée aux administrateurs, journalisée.
- **Migration** : additive (nouvelle table, colonne nullable).
- **État** : IMPLEMENTED.

## D09 — Lien Enseignant ↔ User

- **Décision** : `enseignants.user_id` nullable, **unique**, clé étrangère (`ON DELETE SET NULL` : la suppression d'un compte délie la fiche sans la supprimer). Liaison/déliaison par un administrateur uniquement, journalisée ; le compte lié doit avoir le rôle `enseignant`. Aucun rapprochement par e-mail. Un enseignant connecté ne voit **que ses propres affectations** (`GET /api/mes-affectations`), jamais celles d'un autre ni les données des étudiants.
- **Migration** : additive.
- **État** : IMPLEMENTED.

## D10 — API legacy `/api/matieres`

- **Consommateurs identifiés** : pages Livewire (via `MatiereService`, pas via HTTP), suite de tests ; aucun client externe connu dans le dépôt.
- **Décision** : `enseignant_id` et `coefficient` de `matieres` sont **dépréciés** (documentés comme tels) mais **conservés** ; aucune migration de contraction. Avant toute suppression future : archivage `(matiere_id, enseignant_id, coefficient, date)` puis migration validée explicitement. Les tests existants servent de tests de compatibilité.
- **État** : IMPLEMENTED (documentation) ; contraction BLOCKED sur autorisation explicite (opération destructive).

## D11 — Notes historiques sans programme

- **État actuel** : notes avec `programme_matiere_id` NULL conservées ; aucun rattachement automatique ; moyenne legacy affichée comme indicative.
- **Décision** : conserver ; distinguer visuellement « note historique (sans programme) » ; réconciliation **manuelle supervisée** (rattachement d'une note à un `programme_matiere` choisi, avec motif, journalisé) ; `notes.matiere_id` conservé.
- **État** : APPROVED_TECHNICAL — comportement sûr existant ; réconciliation planifiée (jalon 7).

## D12 — Corrections de données sources

- **Décision** : valeurs importées jamais écrasées silencieusement. Table `corrections_donnees` (cible, champ, valeur source, valeur proposée, motif, proposant, statut `proposee | validee | rejetee`, validateur, dates). Le validateur doit être distinct du proposant si la configuration l'exige (`scolarite.corrections.double_validation`, désactivé par défaut faute de règle officielle). Toute validation passe la ligne `statut_donnees` à `verifie` et est inscrite au journal d'audit.
- **Autorité** : provisoirement les administrateurs ; à confirmer (responsable de scolarité / de parcours).
- **Implémentation (2026-12-05)** : voir `ACADEMIC_WORKFLOWS.md` § Source-data corrections. Écarts assumés par rapport à la décision initiale :
  - statuts `proposee → en_revue → approuvee | rejetee → appliquee`, plus `annulee` et `conflit` (au lieu de `proposee | validee | rejetee`) : l'application est séparée de l'approbation pour revérifier la valeur sous verrou au moment d'écrire, et un conflit (valeur changée entre-temps) est un état explicite, jamais une réécriture silencieuse ;
  - `statut_donnees` passe à `verifie` quand **toutes** les anomalies d'import qui mettent en doute une valeur académique de l'élément sont résolues, et non dès la première correction validée (un élément peut porter plusieurs anomalies) ; une décision en attente (pondérations non vérifiées, règle de choix D07) le laisse « à confirmer » ;
  - la valeur d'origine de l'import est conservée dans `valeurs_importees` (instantané, jamais modifié), en plus de la valeur constatée sur chaque correction.
- **Toujours provisoire** : l'autorité d'approbation (`programmes.gerer`), le droit de proposition des coordinateurs (programmes confiés seulement), la double validation (`scolarite.corrections.double_validation`, désactivée par défaut).
- **État** : mécanisme IMPLEMENTED et testé ; autorité REQUIRES_OFFICIAL_CONFIRMATION.

## D13 — Heures vides

- **Décision** : stockage NULL conservé (existant). Un total horaire est toujours accompagné d'un indicateur `complet` (aucune valeur NULL) ; un total incomplet n'est jamais présenté comme officiel.
- **État** : APPROVED_TECHNICAL — stockage existant ; affichage des totaux planifié.

## D14 — Titres et codes d'ECUE

- **État actuel** : intitulé §3.1 dans `matieres.intitule`, code et intitulé d'annexe conservés (`code_ecue_annexe`, `intitule_annexe`) ; unicité `(unite, matiere)` et `(unite, ordre)` ; pas d'unicité globale du code ECUE (dupliqué entre UE dans les sources).
- **Décision** : conserver ; correction d'intitulé/code via le workflow D12 ; détection de doublons à l'affichage. Pas d'unicité globale.
- **État** : APPROVED_TECHNICAL (existant).

## D15 — Pondérations des langues

- **État actuel vérifié** : ces ECUE sont `incomplet`, `absent` ou `non_confirme` ; `RegleEvaluationService::estCalculable` refuse tout statut autre que `verifie` ; aucune pondération déduite.
- **Décision** : conserver ; l'approbation explicite passe par `RegleEvaluationService::definir(..., Verifie)` (total 100 obligatoire), action d'administrateur journalisée.
- **État** : IMPLEMENTED (sûreté) ; pondérations REQUIRES_OFFICIAL_CONFIRMATION.

## D16 — Garde-fous SQL

- **Vérifié en base** : PostgreSQL 18.6, `btree_gist` 1.8 installé, contrainte d'exclusion `affectations_enseignants_sans_chevauchement` présente sur la base de test.
- **Décision** : contraintes en base pour toute invariante simple (unicité, CHECK, exclusion, index partiels) ; service applicatif en second rideau. Déclencheur de contrainte **différé** « somme des poids = 100 pour une configuration vérifiée » : à ajouter avec un test PostgreSQL dédié (jalon 8).
- **État** : APPROVED_TECHNICAL ; vérifié pour `btree_gist`.

## D17 — Cycle de vie d'un programme

- **Décision** : états `brouillon → en_revue → (a_corriger → en_revue) → approuve → valide (actif) → archive`. Les valeurs existantes `brouillon`, `valide`, `archive` sont **conservées** (aucune donnée transformée) ; `en_revue`, `a_corriger`, `approuve` s'y ajoutent. Transitions contrôlées par un service unique, chacune journalisée (auteur, date, motif). L'activation exige spécialité, année, au moins une UE. La structure (UE, ECUE, règles d'évaluation) est **figée** en `en_revue`, `approuve` et `archive` ; un programme `valide` reste modifiable comme avant, sous le verrou existant (coefficient, crédits et pondérations d'une configuration notée ne changent plus). L'archivage est refusé tant que des inscriptions actives référencent le programme. Approbateur unique (administrateur) en workflow initial, la double validation restant configurable.
- **Autorisation académique requise** : pour l'identité de l'approbateur officiel uniquement.
- **Migration** : CHECK de `programmes.statut` élargi (sur-ensemble, non destructif).
- **État** : IMPLEMENTED.
