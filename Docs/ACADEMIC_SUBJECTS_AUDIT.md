# Audit — Module de gestion des matières académiques

> **Phase 1 + conception de la Phase 2.** Aucun code applicatif n'a été modifié.
> État de vérification : ce document est issu de la lecture du dépôt (`Gestion_etudiants.zip`, branche `main`,
> commit `50044d0`) et des trois fiches matières. **PHP et PostgreSQL ne sont pas disponibles dans l'environnement
> d'audit : aucun test n'a été exécuté.** Toutes les affirmations sur le comportement du code proviennent de la lecture du source.

> **Errata (ajoutés lors de l'implémentation, après relecture des documents sources)**
> 1. Les codes ECUE ne sont pas uniques même **à l'intérieur d'une UE** (`UEO410` utilise deux fois `ECUEF411`) : aucune contrainte d'unicité sur `code_ecue` n'a été créée (le §6.2 proposait « unique par UE »).
> 2. Les tableaux §3.1 de L1 et du début de L2 n'écrivent pas les codes ECUE (présents seulement en annexe) : `code_ecue` (§3.1) est NULL et `code_ecue_annexe` porte le code de l'annexe. Les intitulés du §2.2 ci-dessous sont normalisés ; le fichier d'import conserve séparément l'intitulé §3.1 (matière) et l'intitulé d'annexe.
> 3. Écarts entre la conception proposée et l'implémentation : `regles_evaluation.composante` est devenue une clé vers une table de référence `composantes_evaluation` (ajout d'un type sans migration de schéma) ; `programmes.actif` est remplacé par `programmes.statut` (`brouillon`, `valide`, `archive`) ; `programmes.specialite_id` et `annee_universitaire_id` sont nullables pour un brouillon (CHECK : `valide` exige les deux) ; les colonnes `statut_donnees`, `anomalies` (jsonb) et `source_*` ont été ajoutées pour conserver la traçabilité ; aucun déclencheur « somme des poids = 100 » n'a été créé (non testable sans PostgreSQL).
> 4. Les décisions Q1 à Q11 de la section 0 sont reprises et complétées dans `docs/ACADEMIC_SUBJECTS_PENDING_DECISIONS.md` (D01 à D17).

Légende des statuts : **VÉRIFIÉ** = lu tel quel dans un document · **UNCONFIRMED** = absent, ambigu, contradictoire
ou illisible, à confirmer par un humain · **DÉDUIT** = déduction de l'auditeur, jamais importée sans validation.

---

## 0. Décisions requises avant l'implémentation

L'implémentation (Phases 3 à 7) est **bloquée sur les points marqués ⛔**. Les autres ont une valeur par défaut proposée.

| # | Question | Pourquoi c'est bloquant | Défaut proposé |
|---|---|---|---|
| Q1 ⛔ | La « matière » du projet est-elle l'**ECUE** (élément constitutif), avec l'**UE** comme regroupement ? | Les fiches décrivent UE → ECUE ; c'est l'ECUE qui a heures, coefficient, pondérations. | Oui : `Matiere` = ECUE, `UniteEnseignement` = UE. |
| Q2 ⛔ | Quelle **année universitaire** associer aux données importées ? | Aucune fiche ne mentionne d'année. Un programme exige une année. | Année saisie par vous ; rien d'inventé. |
| Q3 ⛔ | **Mapping des types de note** (`DS`, `EXAMEN`, `TP`) vers les composantes des fiches (*contrôle continu* / *examen final*). | Les fiches pondèrent « contrôle continu » et « examen final » ; elles ne parlent pas de DS. La colonne « TP et autres » existe **dans les deux** blocs. | `DS`→contrôle continu, `EXAMEN`→examen final, `TP`→**à décider**. |
| Q4 ⛔ | **Règles officielles d'agrégation** : moyenne d'UE, moyenne de semestre, seuil de validation, compensation, arrondi, mentions, admission. | Les fiches donnent des coefficients mais **aucune formule ni aucun seuil** (voir §9). | Calcul d'ECUE uniquement ; le reste **indisponible** tant que non confirmé. |
| Q5 | **S6** est absent (la fiche « S5 S6 » ne contient que des UE de S5). | Le niveau L3 est incomplet. | Importer S5 seul, S6 marqué manquant. |
| Q6 | **Valeurs contradictoires** : UEF330 (coef UE 3 vs somme 3,5) et UEF530 (coef UE 1 vs somme 2). | Le coefficient d'UE alimente le calcul de semestre. | Exclure le coefficient d'UE concerné de l'import. |
| Q7 | **Nom du parcours** : « Licence Computer Science — Parcours Génie Logiciel et Système d'information » (fiches) vs « Sciences Informatiques — Génie Logiciel » (énoncé) vs « Licence Systèmes d'Information » (seeder actuel). Et le L1/L2 « tronc commun » est-il partagé entre parcours ? | Détermine `specialites` et le nombre de programmes. | Libellé des fiches ; un seul parcours. |
| Q8 | **Unités optionnelles** (`UEO140`, `UEO410`, `UEO510`) : modélisation du choix ; `UEO510` liste 3 ECUE à 3 crédits pour 6 crédits d'UE. | Sans règle de choix, moyenne et crédits sont faux. | Importer sans coefficient d'UE ; marquer « optionnelle ». |
| Q9 | **Lier les notes** à la configuration de programme (`programme_matiere_id`) et **classes → programme**. Faut-il un historique d'inscription (`inscriptions`) ? | Voir §6. | `notes.programme_matiere_id` + `classes.programme_id` ; pas d'`inscriptions` pour l'instant. |
| Q10 | **Contrat API existant** `/api/matieres` (`coefficient`, `enseignant_id`) : supprimer ou conserver déprécié ? | Casse 53 tests et le contrat JSON. | Déprécier une version, puis retirer. |
| Q11 | **Hygiène Git** : `.env.testing` (mot de passe BD) est suivi par Git malgré `.gitignore` ; 16 modifications non commitées (suppressions de `Docs/*`, vues `⚡*.blade.php`). | Risque de sécurité, et d'écraser du travail. | Ne rien toucher sans votre accord. |

---

## 1. Constats sur l'architecture existante

**Pile** : Laravel `^13.17`, PHP `^8.3`, Pest `^5.3`, Fortify, Livewire/Flux, **PostgreSQL uniquement** (les migrations lèvent une
exception sur tout autre moteur). Conventions : code et messages en **français**, attributs `#[Fillable]`, `casts()` en méthode,
validation via Form Requests, services par module, `Resource` JSON, exceptions métier (`*NonSupprimableException` → 409), 422 pour la
validation, `lockForUpdate` dans les suppressions, conversion des SQLSTATE `23505`/`23503` en erreurs de validation.

| Élément | État actuel |
|---|---|
| Modèles | `User`, `Classe`, `Enseignant`, `Etudiant`, `Matiere`, `Note`. **Aucun** modèle de spécialité, d'année, de semestre, de programme. |
| Rôles | `UserRole` : `admin`, `enseignant`, `etudiant` ; `users.role` + CHECK. `EnsureUserHasRole` protège `/api/*` ; `*Policy` = admin uniquement. |
| Routes API | `routes/api.php` : `etudiants` et `matieres` (`apiResource`, middleware `web, auth, role:admin`). **Aucun endpoint notes ni moyenne.** |
| Calcul | `MoyenneService` (float, pas de `bcmath`) + `config/scolarite.php` (arrondi 2 décimales, seuil 10, mentions 10/12/14/16). Utilisé uniquement par ses tests unitaires. |
| Tests | 10 fichiers de domaine : `MatiereApiTest` (33), `MatiereAuthorizationTest` (7), `MatiereIntegrityTest` (13), `EtudiantApiTest` (26), `EtudiantAuthorizationTest` (10), `EtudiantIntegrityTest` (6), `MoyenneServiceTest` (10), `TypeNoteTest` (2) + tests Auth/Settings. Comptages issus de `grep` sur `it(`/`test(`, **non exécutés**. |
| Garde-fou tests | `tests/bootstrap.php` refuse de démarrer si `DB_DATABASE` ne finit pas par `_test`. `.env.testing` cible `gestion_etudiants_test`. |
| Seeders | `ScolariteSeeder` crée des classes, enseignants, **matières et notes fictives** (`mt_srand`) ; `DatabaseSeeder` l'appelle sans condition. |
| Docs existantes | `docs/database-architecture.md` (décrit un schéma sans année ni semestre : « limite connue »). |

Ce qui doit continuer de fonctionner : module étudiants (inchangé), authentification, `MoyenneServiceTest`, `TypeNoteTest`.

---

## 2. Données académiques extraites

**Sources** (le Markdown converti n'a pas de numérotation de page fiable ; les références sont donc *document + code UE + section de la fiche*) :

| Id | Fichier | Contenu réel |
|---|---|---|
| D1 | `Fiche_matière_-_Licence_Computer_Science_-Tronc_commun.md` | 10 UE : **S1 et S2** (niveau L1) |
| D2 | `Fiche_matière_-GLSI_2.md` | 12 UE : **S3 et S4** (niveau L2) |
| D3 | `Fiche_matière_GLSI_S5_S6.md` | 6 UE : **S5 uniquement** (niveau L3) — **aucune UE de S6** |
| D4 | `sujet_2_gestion_d_tudiants_et_de_notes.md` | Énoncé du mini-projet (pas une source académique) |

**Constantes de tous les documents** : Université de Monastir, Institut Supérieur d'Informatique de Mahdia, domaine Sciences et
Technologies, mention *Computer Science*, **« Licence Computer Science, Parcours : Génie Logiciel et Système d'information »**.
Volumes en heures **présentielles sur 14 semaines**. **Aucune année universitaire n'est indiquée** (UNCONFIRMED, Q2).
Attention : « Mention » dans les fiches désigne la mention du diplôme, **pas** une mention de résultat (passable, bien…).

Le niveau (L1/L2/L3) n'est écrit nulle part : il est **DÉDUIT** de la plage de semestres (S1-S2, S3-S4, S5-S6).

### 2.1 Structure académique réelle

`Parcours → Semestre → UE (code, crédits, coefficient dans le parcours) → ECUE (code, heures C/TD/TP/Autres, crédits, coefficient d'ECUE, pondérations CC/examen)`

Trois grandeurs distinctes, à ne jamais confondre : **crédits** (§3.1), **coefficient d'ECUE** (§6.2), **coefficient d'UE au sein du parcours** (§6.2).
La partie 6.2 est décrite par les fiches comme servant au « calcul de la moyenne de l'ECUE, [aux] coefficients des ECUE et [au] coefficient de l'UE ».
Le code UE porte un préfixe `UEF` / `UET` / `UEO` : seul `UEO` est explicité par les fiches (« Unité Optionnelle ») ; la signification de F et T est **DÉDUITE** (non stockée).

### 2.2 Tableau complet (28 UE, 57 ECUE)

Notation : `C/TD/TP` = heures ; `–` = case vide dans la fiche (≠ 0 vérifié) ; `?` = illisible ; **30/70** = contrôle continu / examen final ;
`⚠n` renvoie à §4. Nom d'ECUE : celui de l'annexe quand il existe, sinon celui de §3.1.

**D1 — L1 (S1, S2)**

| Sem | UE (code) | Crédits UE | Coef UE | Code ECUE | ECUE | C | TD | TP | Créd. | Coef | Éval. |
|---|---|---|---|---|---|---|---|---|---|---|---|
| S1 | Mathématiques 1 (UEF110) | 6 | 3 | ECUE111 | Algèbre 1 | 21 | 21 | – | 3 | 1,5 | 30/70 |
| | | | | ECUE112 | Analyse 1 | 21 | 21 | – | 3 | 1,5 | 30/70 |
| S1 | Algorithmiques & Programmation 1 (UEF120) | 7 | 3,5 | ECUE121 | Algorithmique et structures de données 1 | 21 | 21 | – | 4 | 2 | 30/70 |
| | | | | ECUE122 | Atelier de Programmation 1 | 10,5 | – | 31,5 | 3 | 1,5 | 30/70 (6.3 : soutenance technique du mini-projet) |
| S1 | Systèmes d'exploitation & Architecture (UEF130) | 7 | 3,5 | ECUE131 | Système d'exploitation 1 | 21 | – | 21 | 3 | 1,5 | 30/70 |
| | | | | ECUE132 | Systèmes logiques & Architecture des ordinateurs | 31,5 | 10,5 | 10,5 | 4 | 2 | 30/70 |
| S1 | Logique et Multimédia (UEF140) | 6 | 3 | ECUE141 | Logique formelle | 21 | 10,5 | – | 3 | 1,5 | 30/70 |
| | | | | ECUE142 | Technologies Multimédias | 21 | – | 21 | 3 | 1,5 | 30/70 |
| S1 | Langue et Communication (UET110) | 4 | 2 | ECUET111 | Anglais 1 | – | 21 | – | 2 | 1 | « contrôle continu » ; 40 %/40 %/20 % ⚠6 |
| | | | | ECUET112 | Techniques de communication 1 | – | 21 | – | 2 | 1 | idem ⚠6 |
| S2 | Mathématiques 2 (UEF210) | 6 | 3 | ECUE211 | Algèbre 2 | 21 | 21 | – | 3 | 1,5 | 30/70 |
| | | | | ECUE212 | Analyse 2 | 21 | 21 | – | 3 | 1,5 | 30/70 |
| S2 | Algorithmiques & Programmation 2 (UEF220) | 7 | 3,5 | ECUE221 | Algorithmique, structures de données et complexité | 21 | 21 | – | 3 | 1,5 | 30/70 |
| | | | | ECUE222 | Atelier de programmation 2 | 10,5 | – | 31,5 | 2 | 1 | 30/70 |
| | | | | ECUE223 | Programmation Python | 10,5 | – | 21 | 2 | 1 | 30/70 ⚠3 |
| S2 | Systèmes (UEF230) | 7 | 3,5 | ECUEF231 | Système d'exploitation 2 | 21 | – | 21 | 3 | 1,5 | 30/70 |
| | | | | ECUEF232 | Fondements des réseaux | 31,5 | – | 10,5 | 4 | 2 | 30/70 |
| S2 | Bases de données (UEF240) | 4 | 2 | ECUEF241 | Fondements des bases de données | 21 | 21 | – | 4 | 2 | 30/70 |
| S2 | Langue et Communication (UET210) | 6 | 3 | ECUET211 | Anglais 2 | – | 21 | – | 2 | 1 | « contrôle continu » ; **aucun pourcentage** ⚠6 |
| | | | | ECUET212 | Techniques de communication 2 | – | 21 | – | 2 | 1 | idem |
| | | | | ECUET213 | Culture et Compétences Numériques | – | – | 21 | 2 | 1 | idem |

**D2 — L2 (S3, S4)**

| Sem | UE (code) | Crédits UE | Coef UE | Code ECUE | ECUE | C | TD | TP | Créd. | Coef | Éval. |
|---|---|---|---|---|---|---|---|---|---|---|---|
| S3 | Probabilité (UEF310) | 4 | **vide** ⚠5 | ECUE311 | Probabilité et statistique | 21 | 10,5 | 10,5 | 4 | **vide** ⚠5 | 30/70 |
| S3 | Automates & Optimisation (UEF320) | 4 | 2 | ECUE321 | Théorie des langages et automates | 21 | 10,5 | – | 2 | 1 | 30/70 |
| | | | | ECUE322 | Graphes et optimisation (⚠8 : l'annexe répète « Théorie des langages et automates ») | 21 | 10,5 | – | 2 | 1 | 30/70 |
| S3 | CPOO (UEF330) | 7 | **3** ⚠1 | ECUEF331 | Conception des systèmes d'information | 21 | 21 | – | 3 | 1,5 | 30/70 |
| | | | | ECUEF332 | Programmation Java | 21 | – | 42 | 4 | 2 | 30/70 |
| S3 | Bases de données et réseaux (UEF340) | 5 | 2,5 | ECUEF341 | Ingénierie des bases de données | 21 | – | 21 | 3 | 1,5 | 30/70 |
| | | | | ECUEF342 | Services des réseaux | 21 | – | 10,5 | 2 | 1 | 30/70 |
| S3 | Langue et Culture (UET140) ⚠7 | 4 | 2 | ECUET311 | Anglais 3 | – | 21 | – | 2 | 1 | « contrôle continu » ; aucun pourcentage ⚠6 |
| | | | | ECUET312 | Gestion d'entreprise | 21 | – | – | 2 | 1 | idem |
| S3 | Unité Optionnelle 1 (UEO140) ⚠7 | 6 | **vide** | ECUEO311 | Techniques d'infographie | 21 | – | 10,5 | 3 | **vide** | **6.2 vide** |
| | | | | ECUEO312 | Frameworks de développement | 21 | – | 10,5 | 3 | **vide** | **6.2 vide** |
| S4 | Bases de Données (UEF410) | 4 | 2 | ECUEF411 | Entrepôts de données | 21 | ? | ? | 2 | 1 | 30/70 |
| | | | | ECUEF412 (écrit « ECUEF4112 » en 3.1 et 6.2) ⚠8 | Administration des bases de données | 10,5 | ? | ? | 2 | 1 | 30/70 ; un seul des TD/TP vaut 21 ⚠4 |
| S4 | Indexation et Web (UEF420) | 5 | 2,5 | ECUEF421 | Techniques d'indexation et recherche multimédia | 21 | – | 10,5 | 2 | 1 | 30/70 |
| | | | | ECUEF422 | Technologies et programmation web | 21 | – | 21 | 3 | 1,5 | 30/70 |
| S4 | Compilation et Tests (UEF430) | 5 | 2,5 | ECUEF431 | Techniques de compilation | 21 | 10,5 | 21 | 3 | 1,5 | 30/70 |
| | | | | ECUEF432 | Tests des logiciels (Certification ISTQB) | 21 | – | 10,5 | 2 | 1 | 30/70 |
| S4 | Intelligence Artificielle (UEF440) | 4 | 2 | ECUEF441 | Fondements de l'IA (Programmation IA) | 21 | – | 21 | 4 | 2 | 30/70 |
| S4 | Langue et Éthique (UET410) | 6 | 3 | ECUET411 | Anglais 4 | – | 21 | – | 2 | 1 | 20/80 ⚠6 |
| | | | | ECUET412 | Droit informatique, protection des données et éthique | 21 | – | – | 2 | 1 | 20/80 |
| | | | | ECUET413 | Projet fédéré (méthode Agile) | – | – | 21 | 2 | 1 | 100 % examen/TP et autres |
| S4 | Unité Optionnelle 2 (UEO410) | 6 | **vide** | ECUEF411 ⚠8 | Programmation Python Avancée | 10,5 | – | 21 | 3 | **vide** | **6.2 vide** |
| | | | | ECUEF411 ⚠8 | Introduction à l'IoT | 21 | – | 10,5 | 3 | **vide** | **6.2 vide** |

**D3 — L3 (S5 uniquement)**

| Sem | UE (code) | Crédits UE | Coef UE | Code ECUE | ECUE | C | TD | TP | Créd. | Coef | Éval. |
|---|---|---|---|---|---|---|---|---|---|---|---|
| S5 | Cloud et Big Data (UEF510) | 5 | 2,5 | ECUEF511 ⚠8 | Framework et technologies Big Data | 10,5 | – | 21 | 2 | 1 | 30/70 |
| | | | | ECUEF512 ⚠8 | Virtualisation et Cloud | 21 | – | 21 | 3 | 1,5 | 30/70 |
| S5 | Développement d'applications (UEF520) | 5 | 2,5 | ECUEF521 | Développement mobile | 10,5 | – | 21 | 2 | 1 | 30/70 |
| | | | | ECUEF522 | Développement d'applications réparties | 21 | – | 21 | 3 | 1,5 | 30/70 |
| S5 | Machine Learning et Sécurité (UEF530) | 4 | **1** ⚠1 | ECUEF531 | Machine learning | 21 | – | 21 | 2 | 1 | 30/70 |
| | | | | ECUEF532 | Sécurité informatique | 21 | – | 10,5 | 2 | 1 | 30/70 |
| S5 | Architecture SOA et Services Web (UEF540) | 4 | 2 | ECUEF541 | Architecture SOA et services web | 21 | – | 21 | 4 | 2 | 30/70 |
| S5 | Langue et Entreprenariat (UET510) | 6 | 3 | ECUET511 (annexe : ECUEF511 ⚠8) | Anglais 5 | 21 | – | – | 2 | 1 | 20/80 ⚠6 |
| | | | | ECUET512 (annexe : ECUEF512) | Entreprenariat | 21 | – | – | 2 | 1 | 20/80 |
| | | | | ECUET513 (annexe : ECUEF513) | Préparation à l'environnement professionnel | 10,5 | 10,5 | – | 2 | 1 | 20/80 |
| S5 | Unité Optionnelle 3 (UEO510) | 6 ⚠2 | **vide** | ECUEF511 ⚠8 | Analyse de données avec le langage R | 10,5 | – | 21 | 3 | 1,5 | 30/70 |
| | | | | ECUEF512 ⚠8 | IoT : Applications et Plateformes | 10,5 | – | 21 | 3 | 1,5 | 30/70 |
| | | | | ECUEF513 ⚠8 | Développement avancé à base d'API | 10,5 | – | 21 | 3 | 1,5 | 30/70 (6.3 : validation des mini-projets) |

**Régime d'évaluation (6.1)** : *régime mixte* pour toutes les UE sauf `UET110`, `UET210`, `UET140`, `UET410`, `UET510` (*contrôle continu*).
**Pré-requis (§2 des fiches)** : textuels, partiellement vides, sans lien vers des codes d'UE (ex. UEF410 : « Conception des Systèmes d'Information »,
UEF440 : « algorithmique et programmation, la logique des prédicats »). Ils ne permettent **pas** de construire un graphe de dépendances fiable : **non modélisés** (texte libre éventuel).

---

## 3. Comparaison des trois niveaux

**Aucune matière n'est réutilisée à l'identique entre L1, L2 et L3** : chaque ECUE a un intitulé distinct.
Ressemblances de noms à ne **pas** fusionner :

| Famille de noms | Occurrences | Verdict |
|---|---|---|
| Langue et Communication / Culture / Éthique / Entreprenariat | UET110 (S1), UET210 (S2), UET140 (S3), UET410 (S4), UET510 (S5) | UE **différentes** (ECUE différents). « Langue et Communication » existe deux fois (S1 et S2) avec des ECUE et des crédits différents (4 vs 6). |
| Anglais 1…5, Techniques de communication 1-2 | 1 par semestre | ECUE **distincts**, pondérations qui diffèrent (40/40/20, aucune, 20/80). |
| Système d'exploitation 1 / 2 ; UE « Systèmes d'exploitation & Architecture » vs « Systèmes » | S1, S2 | Distincts. |
| Bases de données | UEF240 (S2 « Fondements »), UEF340 (S3 « Ingénierie »), UEF410 (S4 « Entrepôts/Administration ») | **Trois** UE différentes au nom voisin. |
| Algorithmique 1 vs « …et complexité » ; Atelier de programmation 1 vs 2 | S1, S2 | Distincts. |
| Programmation Python / Python Avancée ; IoT (« Introduction à l'IoT » vs « IoT : Applications et Plateformes ») | S2 / S4 / S5 | Distincts. |
| Unité Optionnelle 1, 2, 3 | S3, S4, S5 | Contenus différents. |

**Coefficients et heures** : ils diffèrent entre ECUE (de 1 à 2 pour les coefficients). Une même matière ne figure qu'une fois : la différence
« même matière, coefficient différent selon l'année » **n'est pas observable** dans ces documents, mais le modèle doit la permettre (exigence du sujet).
**Pondérations** : 30/70 dans la grande majorité ; 20/80 pour les langues de S4-S5 ; 40/40/20 ou absentes pour S1-S3 ; 100 % pour le projet fédéré.
**Totaux** : crédits par semestre — S1 : 6+7+7+6+4 = **30** ; S2 : 6+7+7+4+6 = **30** ; S3 : 4+4+7+5+4+6 = **30** ; S4 : 4+5+5+4+6+6 = **30** ; S5 : 5+5+4+4+6+6 = **30** (calcul de l'auditeur, cohérent avec 30 ECTS/semestre).

---

## 4. Incohérences, ambiguïtés, informations manquantes

| # | Sujet | Constat | Action |
|---|---|---|---|
| ⚠1 | Coefficient d'UE ≠ somme des ECUE | **UEF330** : ECUE 1,5 + 2 = **3,5**, UE indiqué **3**. **UEF530** : ECUE 1 + 1 = **2**, UE indiqué **1**. Les 22 autres UE qui ont à la fois des coefficients d'ECUE et un coefficient d'UE sont cohérentes (somme = coefficient d'UE) ; 4 UE n'ont aucun coefficient d'UE (⚠5, UEO). | Ne pas importer le coefficient d'UE de ces deux UE ; **Q6**. |
| ⚠2 | UEO510 : crédits | 3 ECUE × 3 = **9** crédits ; l'UE en annonce **6** ; totaux horaires (21 C / 42 TP) = **2** ECUE sur 3. Piste : choix de 2 parmi 3. | **Q8** ; ne rien déduire. |
| ⚠3 | UEF220 : total horaire | Ligne « Total » sans TD, alors que l'ECUE 1 a 21 h de TD (total attendu : 42 / 21 / 52,5). | Importer les lignes d'ECUE, **ignorer** les totaux. |
| ⚠4 | UEF410 : colonnes TD/TP | Tableau extrait d'une image : les « 21 » ne sont pas attribuables à TD ou TP. | Heures de cours importées ; TD/TP **UNCONFIRMED**. |
| ⚠5 | UEF310 | Coefficients d'ECUE et d'UE **vides**. | Coefficient NULL. |
| ⚠6 | Pondérations non standard | UET110 : 40 % / 40 % / 20 % placés dans les colonnes *type d'épreuve* (CC écrit, examen écrit, examen TP) et non dans « Pondération », alors que le régime est « contrôle continu » (sans examen final). UET210, UET140 : croix sans pourcentage. UET410/UET510 : régime « contrôle continu » mais pondération 20 %/80 % avec « examen final ». UET410/ECUET413 : 100 % sur l'examen TP/autres. | Seules les pondérations lisibles et cohérentes (somme = 100) sont importables ; **les autres : NULL + rapport de revue**. |
| ⚠7 | Codes UE incohérents avec le semestre | UET140 et UEO140 sont en S3 (UE `…3xx` attendus, ECUE `ECUET31x`/`ECUEO31x`). | Conserver le code **tel qu'écrit** ; signaler. |
| ⚠8 | Codes ECUE **non uniques** | `ECUEF411` : 3 ECUE différentes (Entrepôts, Python Avancée, IoT). `ECUEF511/512/513` : utilisés dans **UEF510, UET510 (annexes) et UEO510**. `ECUEF4112` (3.1/6.2) vs `ECUEF412` (annexe). L'annexe de UEF320 donne deux fois le même titre. | **Le code ECUE ne peut pas être une clé unique** : il est stocké comme attribut, unique seulement dans une UE. |
| ⚠9 | Libellés légèrement différents entre §3.1 et annexes | « Cloud et Virtualisation » vs « Virtualisation et Cloud » ; « Framework et technologies Big » (annexe tronquée) ; « Système d'exploitation » sans numéro en annexe. | Libellé de l'annexe de préférence ; à valider. |
| ⚠10 | Niveau et parcours | Ni l'année, ni le niveau, ni le caractère « tronc commun » (S1-S2) n'est formalisé ; le titre de D2 mêle « S3+S4 » et « S1+S2 ». | **Q2, Q7**. |
| ⚠11 | S6 | Aucune UE. | **Q5**. |
| ⚠12 | Arrondi, seuils, mentions, compensation, session de rattrapage | **Absents** des trois fiches. | Voir §9. |

---

## 5. Problèmes du schéma existant

1. **`matieres.enseignant_id NOT NULL`** : un enseignant est lié à vie à une matière ; aucun historique, aucune année. C'est le défaut central à corriger.
2. **`matieres.coefficient`** global : impossible d'avoir deux coefficients pour la même matière dans deux programmes ; pas de crédits, pas d'heures, pas de semestre.
3. **Pas de code** de matière ni d'UE ; `lower(intitule)` unique à l'échelle de toute l'application (acceptable pour l'identité d'une matière, à conserver).
4. **`classes`** sans niveau, spécialité ni année ; code unique global (une classe « L2-GL » ne peut pas exister deux années de suite).
5. **`notes.matiere_id`** seul : une note ne porte ni année ni programme, donc pas de pondération d'épreuve ni de coefficient « du moment ». Si un coefficient change l'an prochain, les anciennes moyennes changeraient en silence.
6. **`etudiants.classe_id`** : le passage à l'année suivante écrase l'appartenance précédente (aucun historique).
7. **`MoyenneService`** : moyenne de matière = moyenne arithmétique de **toutes** les notes tous types confondus ; calcul en **`float`** (l'exigence est « decimal-safe ») ; l'arrondi est fait à la fin, mais en flottant.
8. **`ScolariteSeeder`** inclut des matières « officielles-d'apparence » (ex. coefficient 3 pour « Architectures orientées services ») : mélange données de démonstration / références, et appel inconditionnel depuis `DatabaseSeeder`.
9. Les **tests du module Matière** (53) et `MatiereResource`/`MatiereService`/Form Requests encodent `enseignant_id` et `coefficient` comme obligatoires.
10. **Dépôt** : `.env.testing` (contient `DB_PASSWORD`) est **suivi par Git** alors qu'il figure dans `.gitignore` ; un dossier `Docs/` (suivi) coexiste avec `docs/` (cassé sur systèmes insensibles à la casse) ; 16 modifications non commitées.

---

## 6. Architecture proposée

### 6.1 Principes

* **Matiere** = identité réutilisable d'une matière (ECUE). Pas d'enseignant, pas de coefficient, pas d'heures.
* **Programme** (curriculum) = spécialité × niveau × année ; il contient des **UE** ; chaque UE contient des **lignes de matière** (`programme_matieres`) qui portent heures, crédits, coefficient et pondérations.
* **AffectationEnseignant** = enseignant ↔ ligne de matière, avec période ; l'historique est conservé.
* **Note** → `programme_matiere_id` : une note garde le contexte exact (coefficient, pondérations, année).

Pas de table `niveaux` (3 valeurs figées L1/L2/L3 + CHECK, comme `users.role`) ni de table `semestres` (entier 1-6 + CHECK). Pas de table de pré-requis (non exploitables, §2.2).
Pas de `type_enseignement` / groupes d'affectation : **rien dans les documents ne l'exige** (§2.1 de l'énoncé : « seulement si les exigences le justifient »).

### 6.2 Tables

| Table | Statut | Rôle |
|---|---|---|
| `specialites` | **nouvelle** | Parcours (`code`, `intitule`, `actif`). |
| `annees_universitaires` | **nouvelle** | `libelle` (ex. `2026-2027`), `date_debut`, `date_fin`, `actif`. |
| `programmes` | **nouvelle** | Curriculum : `specialite_id`, `annee_universitaire_id`, `niveau` (L1-L3), `actif`. Unique `(specialite, annee, niveau)`. |
| `unites_enseignement` | **nouvelle** | UE **d'un programme** : `programme_id`, `code`, `intitule`, `semestre`, `credits`, `coefficient` (nullable), `optionnelle`. Unique `(programme_id, code)`. |
| `matieres` | **modifiée** | Identité : `code` (nullable, non unique), `intitule` (unique insensible à la casse, conservé), `description`, `actif`. |
| `programme_matieres` | **nouvelle** | Matière dans une UE : `unite_enseignement_id`, `matiere_id`, `code_ecue`, `ordre`, heures `cours/td/tp/autres` (nullable = non renseigné), `credits`, `coefficient` (nullable), `regime` (mixte/contrôle continu), `source` (document + section). Unique `(unite, matiere)` et `(unite, code_ecue)` si non nul. |
| `regles_evaluation` | **nouvelle** | Pondérations d'une ligne de matière : `programme_matiere_id`, `composante`, `poids`. Unique `(programme_matiere_id, composante)`. Somme = 100 exigée. |
| `affectations_enseignants` | **nouvelle** | `programme_matiere_id`, `enseignant_id`, `date_debut`, `date_fin` (nullable). |
| `classes` | **modifiée** | + `programme_id` nullable (FK `RESTRICT`). |
| `notes` | **modifiée** | + `programme_matiere_id` (nullable pendant la transition, puis obligatoire pour les nouvelles notes). |

**Pourquoi `unites_enseignement` est par programme et non une entité réutilisable** : l'UE n'a pas d'identité propre au-delà du code ; ses crédits et son coefficient sont déjà
« de l'année ». Une table réutilisable + une table de configuration doublerait les tables sans bénéfice. Le code UE permet de relier les années entre elles. *(Contre-argument : si vous voulez comparer une UE d'une année à l'autre via une clé, ajoutons `unites_enseignement_ref`.)*

**Pourquoi `regles_evaluation` en lignes** : les fiches ont 2 composantes (30/70), parfois 3 (40/40/20) ou 1 (100 %). Deux colonnes fixes ne couvrent pas ces cas ; des lignes oui. La composante est une valeur contrôlée
(`CONTROLE_CONTINU`, `EXAMEN_FINAL`, plus d'éventuelles autres après **Q3**).

### 6.3 Contraintes de base de données

* `programmes.niveau IN ('L1','L2','L3')` ; `unites_enseignement.semestre BETWEEN 1 AND 6` ; cohérence niveau/semestre vérifiée par le service (S1-S2 ↔ L1…) et testée.
* Décimaux : coefficients `numeric(4,2)` > 0 (comme l'existant) ; heures `numeric(5,2)` ≥ 0 ; poids `numeric(5,2)` ∈ ]0 ; 100] ; crédits `smallint` ≥ 0.
* Somme des poids = 100 par ligne de matière : `CONSTRAINT TRIGGER … DEFERRABLE INITIALLY DEFERRED` PostgreSQL (une contrainte `CHECK` ne peut pas sommer des lignes) **+** validation en service. Une ligne **sans** règle est autorisée et signifie « calcul de moyenne indisponible ».
* Affectations : `CHECK (date_fin IS NULL OR date_fin >= date_debut)` et **contrainte d'exclusion** `EXCLUDE USING gist (programme_matiere_id WITH =, daterange(date_debut, date_fin, '[]') WITH &&)` (extension `btree_gist`) : deux enseignants ne peuvent pas se chevaucher sur la même ligne. Remplacer un enseignant = clôturer l'affectation (`date_fin`) puis en créer une nouvelle, dans une transaction.
* Toutes les FK en `RESTRICT` (aucun `CASCADE`), cohérent avec `docs/database-architecture.md §8`. Désactivation (`actif`) plutôt que suppression pour matières, programmes, spécialités et années.
* Index : FK composites ci-dessus ; `programme_matieres(matiere_id)` (matières utilisées dans quels programmes) ; `notes(etudiant_id, programme_matiere_id)` ; `affectations_enseignants(enseignant_id, date_debut)`.
* « Un étudiant ne peut pas recevoir une note hors de son programme » : une FK ne peut pas l'exprimer ; contrôle dans le service **et** déclencheur de secours en base (à décider en Phase 2 si vous le souhaitez ; sinon test uniquement).

### 6.4 Schéma (Mermaid)

```mermaid
erDiagram
    SPECIALITES ||--o{ PROGRAMMES : "propose"
    ANNEES_UNIVERSITAIRES ||--o{ PROGRAMMES : "regroupe"
    PROGRAMMES ||--o{ UNITES_ENSEIGNEMENT : "contient"
    PROGRAMMES ||--o{ CLASSES : "suivi par"
    UNITES_ENSEIGNEMENT ||--o{ PROGRAMME_MATIERES : "composée de"
    MATIERES ||--o{ PROGRAMME_MATIERES : "configurée par"
    PROGRAMME_MATIERES ||--o{ REGLES_EVALUATION : "pondère"
    PROGRAMME_MATIERES ||--o{ AFFECTATIONS_ENSEIGNANTS : "enseignée via"
    ENSEIGNANTS ||--o{ AFFECTATIONS_ENSEIGNANTS : "reçoit"
    PROGRAMME_MATIERES ||--o{ NOTES : "évaluée par"
    ETUDIANTS ||--o{ NOTES : "obtient"
    CLASSES ||--o{ ETUDIANTS : "contient"

    PROGRAMMES { bigint id PK
        bigint specialite_id FK
        bigint annee_universitaire_id FK
        varchar2 niveau "L1|L2|L3"
        boolean actif }
    UNITES_ENSEIGNEMENT { bigint id PK
        bigint programme_id FK
        varchar code "UK avec programme_id"
        smallint semestre "1..6"
        smallint credits
        numeric_4_2 coefficient "nullable"
        boolean optionnelle }
    MATIERES { bigint id PK
        varchar code "nullable"
        varchar150 intitule UK
        boolean actif }
    PROGRAMME_MATIERES { bigint id PK
        bigint unite_enseignement_id FK
        bigint matiere_id FK
        varchar code_ecue
        numeric_5_2 heures_cours
        numeric_5_2 heures_td
        numeric_5_2 heures_tp
        smallint credits
        numeric_4_2 coefficient "nullable"
        varchar regime }
    REGLES_EVALUATION { bigint id PK
        bigint programme_matiere_id FK
        varchar composante
        numeric_5_2 poids "somme = 100" }
    AFFECTATIONS_ENSEIGNANTS { bigint id PK
        bigint programme_matiere_id FK
        bigint enseignant_id FK
        date date_debut
        date date_fin "nullable, sans chevauchement" }
```

---

## 7. Stratégie de migration (non destructive, en trois temps)

1. **Expansion** (migrations additives) : création des nouvelles tables ; `matieres` reçoit `code`, `description`, `actif` ; `matieres.coefficient` et `matieres.enseignant_id` deviennent **nullables** ; `classes.programme_id` et `notes.programme_matiere_id` nullables. Aucune donnée supprimée ; l'API et les 53 tests existants fonctionnent encore.
2. **Archivage puis migration des données** : avant tout retrait, copie des couples `(matiere_id, enseignant_id, coefficient)` dans une table d'archive `matieres_legacy` (lecture seule). **Les anciennes notes ne sont pas rattachées automatiquement** : sans lien classe → programme, on fabriquerait un contexte. Elles restent consultables via `matiere_id` ; `MoyenneService` garde un chemin « legacy » (moyenne arithmétique) tant que `programme_matiere_id` est nul.
3. **Contraction** (migration séparée, **après votre validation et un export**) : suppression de `matieres.enseignant_id` et `matieres.coefficient`, `down()` les recréant depuis l'archive. Aucune suppression sans cette étape explicite.

Les données officielles passent par un **import dédié** (commande artisan + classe d'import, idempotente, §9 du futur `ACADEMIC_DATA_IMPORT.md`), **jamais** par les factories ni `ScolariteSeeder`. Les factories restent des données de test ; `ScolariteSeeder` doit cesser d'être appelé par `DatabaseSeeder` en environnement de production (à confirmer).

---

## 8. Autorisation proposée

| Action | Admin | Enseignant | Étudiant | Invité |
|---|---|---|---|---|
| Voir le catalogue des matières, programmes, UE | ✔ | ✔ (lecture) | ✘ | ✘ |
| Voir les affectations | ✔ | ✔ (les siennes seulement, **si** `enseignants` est lié à `users`, ce qui n'existe pas aujourd'hui) | ✘ | ✘ |
| Créer/modifier matières, programmes, règles, affectations | ✔ | ✘ | ✘ | ✘ |

Point d'attention : `Enseignant` n'est pas relié à `User` (aucune clé commune). « Ses propres affectations » est donc **impossible sans nouvelle liaison** ; par défaut : lecture globale pour les enseignants, ou admin seul. **À trancher.** Les Policies, Form Requests (`prohibited` sur les champs protégés, comme l'existant) et la validation serveur s'appliquent ; aucun rôle ni propriétaire n'est accepté du client.

---

## 9. Règles de calcul

### 9.1 Ce que les documents établissent (VÉRIFIÉ)

* Moyenne d'**ECUE** = combinaison pondérée de composantes : 30 % contrôle continu + 70 % examen final (majorité), 20 %/80 % (UET410, UET510 : Anglais, Droit, Entreprenariat, Préparation pro), 100 % examen/TP pour `ECUET413`.
* Chaque ECUE a un **coefficient** (1 à 2) ; chaque UE a un **coefficient dans le parcours**.
* En 6.2, les fiches annoncent que ces coefficients servent à calculer la moyenne de l'ECUE, les coefficients des ECUE et le coefficient de l'UE : **la finalité des coefficients est donc documentée, la formule ne l'est pas.**

### 9.2 Ce qui n'est PAS établi (UNCONFIRMED — calcul indisponible jusqu'à confirmation, Q4)

| Règle | État |
|---|---|
| Moyenne d'UE = Σ(moyenne ECUE × coef ECUE) / Σ coef ECUE | **DÉDUIT** du titre de 6.2 ; non écrit explicitement. |
| Moyenne de semestre = Σ(moyenne UE × coef UE) / Σ coef UE | **DÉDUIT**, idem. |
| Moyenne annuelle | Aucune règle. |
| Seuil de validation d'une UE / d'un semestre (10 ?) | Absent. Le seuil 10 de `config/scolarite.php` vient de l'équipe, pas des fiches. |
| Compensation entre UE, rattrapage, notes éliminatoires | Absent. |
| Arrondi (nombre de décimales, moment de l'arrondi) | Absent ; l'existant utilise 2 décimales. |
| Mentions (passable/assez bien/bien/très bien) et seuils | **Aucune dans les fiches** ; seuils 10/12/14/16 issus du CDC de l'équipe (RG7). |
| Rôle des **crédits** dans la validation | Absent. |
| Notes manquantes (composante absente : zéro ? exclue ? moyenne indisponible ?) | Absent. |
| Mapping `DS`/`EXAMEN`/`TP` ↔ composantes | **Q3**. |

### 9.3 Conséquence pour l'implémentation

* Seule la **moyenne d'ECUE** sera réellement calculée, **si** les poids de la ligne sont complets (somme = 100) ; sinon le service renvoie « indisponible ».
* Les moyennes d'UE/semestre, la mention et l'admission restent **explicitement indisponibles** (résultat typé « règle non confirmée ») tant que Q4 n'est pas résolue. `MoyenneService` et `config/scolarite.php` ne sont pas supprimés (compatibilité), mais deviennent le chemin « legacy ».
* Calcul en décimal exact : `bcmath` si l'extension est présente (à vérifier), sinon objet valeur sur entiers (centièmes). **Aucun paquet n'est ajouté** (`AGENTS.md`).
* Conformément à l'énoncé, l'arrondi ne sera appliqué qu'en sortie ; la règle exacte reste à confirmer.

---

## 10. Risques et compatibilité

| Risque | Mesure |
|---|---|
| Rupture de `/api/matieres` (champs `coefficient`, `enseignant_id`) et de 53 tests | Phase d'expansion non cassante ; dépréciation puis retrait, **Q10**. |
| Données officielles incomplètes ou contradictoires importées comme vraies | Import **par champ** : toute valeur ambiguë est exclue et listée dans un rapport de revue (§4). |
| Notes historiques sans contexte | Non rattachées automatiquement ; chemin legacy conservé. |
| Contrainte d'exclusion : extension `btree_gist` | Nécessite le droit `CREATE EXTENSION` ; à vérifier sur la base cible, sinon repli sur contrainte applicative + test. |
| Clé `code_ecue` non unique dans les sources | Jamais utilisée comme clé globale (§4 ⚠8). |
| Tests non exécutables ici | Aucune affirmation de réussite ; vous devrez lancer `php artisan test` sur la base `_test`. |
| Fuite de secret : `.env.testing` suivi par Git | À traiter hors de ce module (**Q11**). |
| Surcharge du schéma | Pas de `niveaux`, `semestres`, `inscriptions`, groupes d'affectation, pré-requis ; ajoutables si une exigence les justifie. |

---

## 11. Prochaine étape

Après vos réponses à **Q1 à Q4 au minimum** (et Q9 pour le lien notes → programme), j'implémenterai par petites étapes :
migrations d'expansion → modèles/factories → import officiel → services de calcul → API → tests, en vous présentant le diff à chaque étape,
sans commit ni push.
