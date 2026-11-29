# Rapport d'implémentation — module des matières académiques

> **Aucun test, aucune migration et aucun script PHP n'a été exécuté.** L'environnement de développement de ce travail ne dispose ni de PHP, ni de Composer, ni de PostgreSQL, et n'a pas d'accès réseau. Le code a été écrit et relu à la main ; seule une vérification structurelle grossière (équilibre des parenthèses/accolades, en-têtes, `use` résolus vers des fichiers existants) et la validation du fichier JSON de données par script Python ont été faites. **Il faut donc exécuter la suite de tests sur la base `_test` avant toute confiance** (voir §10).

## 1. État initial du dépôt

| Élément | Valeur |
|---|---|
| Branche | `main` |
| Commit de départ (HEAD) | `50044d08d4585ca11a9a433ddb0734dbf83d8451` |
| Modifications préexistantes de l'utilisateur (non incluses dans le patch) | 10 suppressions suivies (`Docs/*.patch`, `Docs/*.pdf`, `Docs/sujet_2_*.md`, 5 vues `resources/views/pages/settings/⚡*.blade.php`) et 6 fichiers non suivis (le PDF du cahier des charges sous `docs/` et 5 vues `⚡*.blade.php` re-créées) |

Méthode : les fichiers ont été développés dans un **clone propre du commit de départ** (`git clone` local) ; le dépôt de l'utilisateur n'a pas été touché (ni `commit`, `push`, `reset`, `stash`, `rebase`, changement de branche, ni modification de `.env` / `.env.testing`). Le patch est donc, par construction, indépendant des modifications préexistantes.

## 2. Fonctionnalités implémentées

* **Base de données** : 7 tables demandées + `composantes_evaluation` (valeurs contrôlées des composantes d'évaluation) ; expansion non destructive de `matieres`, `classes`, `notes`.
* **Modèles, enums, factories** : `Specialite`, `AnneeUniversitaire`, `Programme`, `UniteEnseignement`, `ProgrammeMatiere`, `ComposanteEvaluation`, `RegleEvaluation`, `AffectationEnseignant` ; enums `Niveau`, `StatutProgramme`, `StatutDonnees`, `StatutEvaluation`, `RegimeEvaluation`, `AnomalieAcademique`.
* **Intégrité** : niveaux L1-L3 (CHECK), semestres 1-6 (CHECK + compatibilité niveau/semestre dans `ProgrammeService`), coefficients > 0, heures ≥ 0, crédits ≥ 0, poids dans ]0 ; 100], total = 100 (service + revérification à chaque calcul), périodes d'affectation valides, non-chevauchement, `valide` ⇒ spécialité et année (CHECK), configuration verrouillée dès qu'une note la référence.
* **Évaluation** : `RegleEvaluationService` (2, 3 composantes, composante unique à 100 %, types futurs sans migration) ; statuts `verifie` / `incomplet` / `non_confirme` / `absent` ; `MoyenneEcueService` (calcul exact en centièmes, aucune virgule flottante, aucun arrondi prématuré, moyenne indisponible si note manquante ou règle non vérifiée). **Seule la moyenne d'un ECUE est calculée.**
* **Affectations** : création, remplacement (clôture la veille, historique conservé), historique, affectation en vigueur ; transaction + verrou de ligne + contrainte d'exclusion `btree_gist` si installable.
* **Notes** : `NoteService::enregistrer` (contexte = programme valide de la classe actuelle de l'étudiant, rattachement à `programme_matiere_id`, borne 0-20).
* **Import** : `php artisan academic:import [--dry-run] [--file=] [--report=]`, idempotent, mode « création seule », rapport structuré.
* **API** (admin uniquement) : `GET /api/programmes`, `GET /api/programmes/{id}`, `GET|POST /api/programme-matieres/{id}/affectations`, `POST /api/affectations/{id}/remplacement`. Réponse 409 pour les conflits (`ConflitAcademiqueException`).
* **Compatibilité** : API `/api/matieres` et `MoyenneService` inchangés fonctionnellement ; `MatiereResource` renvoie `null` (et non `0.0`) pour le coefficient d'une matière officielle ; `MatiereService::supprimer` refuse (409) la suppression d'une matière utilisée par un programme.

### Non implémenté volontairement (décisions requises)

Rattachement `DS`/`EXAMEN`/`TP` ↔ composantes (D02) ; moyennes d'UE, de semestre, annuelle, compensation, admission, mentions officielles (D03-D05) ; contraction des colonnes `matieres.enseignant_id` / `coefficient` (D10) ; table `inscriptions` (D08, schéma proposé ci-dessous) ; API d'écriture de programmes et workflow de validation (D17) ; droits des enseignants (D09) ; déclencheur « somme = 100 » (D16).

## 3. Fichiers

**81 fichiers** (≈ 8 000 lignes ajoutées, 10 lignes supprimées), dont 10 modifiés et 71 créés.

Modifiés : `app/Http/Resources/MatiereResource.php`, `app/Models/{Classe,Enseignant,Matiere,Note}.php`, `app/Services/MatiereService.php`, `bootstrap/app.php`, `database/factories/{MatiereFactory,NoteFactory}.php`, `routes/api.php` .

Créés : 10 migrations `2026_11_12_100000…100900_*`, 8 modèles, 6 enums, 1 exception, 6 services + 2 classes d'import + `Support/Centiemes`, 3 policies, 3 requêtes, 4 ressources, 2 contrôleurs, 1 commande, 6 factories, `database/data/academic/glsi_fiches_matieres.json`, 4 documents (`ACADEMIC_SUBJECTS_AUDIT.md`, `ACADEMIC_SUBJECTS_PENDING_DECISIONS.md`, `ACADEMIC_IMPORT_REVIEW.md`, ce rapport) et 13 fichiers de test.

## 4. Changements de schéma

Tous additifs, aucune colonne ni donnée supprimée.

| Table | Changement |
|---|---|
| `specialites`, `annees_universitaires` | nouvelles, **vides** (aucune spécialité ni année inventée) |
| `programmes` | nouvelle ; `specialite_id`, `annee_universitaire_id` nullables ; `statut` (`brouillon` par défaut) ; `reference_import` unique ; CHECK `valide` ⇒ spécialité et année |
| `unites_enseignement` | nouvelle ; crédits/coefficient nullables ; `statut_donnees`, `anomalies` (jsonb), `source_document`, `source_section` |
| `matieres` | + `code`, `description`, `actif`, `import_key` (unique) ; `coefficient` et `enseignant_id` **deviennent nullables** (colonnes conservées) |
| `composantes_evaluation` | nouvelle ; 2 lignes insérées par la migration : `CONTROLE_CONTINU`, `EXAMEN_FINAL` (les deux composantes des fiches) |
| `programme_matieres` | nouvelle ; heures/crédits/coefficient nullables ; `code_ecue`, `code_ecue_annexe` (**non uniques**), `intitule_annexe`, `evaluation_statut`, `statut_donnees`, `anomalies`, sources ; uniques `(unité, matière)` et `(unité, ordre)` |
| `regles_evaluation` | nouvelle ; poids `numeric(5,2)` dans ]0 ; 100] ; unique `(configuration, composante)` |
| `affectations_enseignants` | nouvelle ; `date_fin` nullable ; CHECK `fin ≥ début` ; EXCLUDE gist si `btree_gist` disponible (tenté dans un SAVEPOINT : un échec n'interrompt pas la migration) |
| `classes` | + `programme_id` nullable (RESTRICT) |
| `notes` | + `programme_matiere_id` nullable (RESTRICT) ; les notes existantes ne sont pas rattachées |

Toutes les clés étrangères sont en `RESTRICT` (SQLSTATE **23001** à la suppression sous PostgreSQL, comme dans les tests existants). `down()` des migrations : suppression des tables/colonnes ajoutées ; pour `matieres`, le retour arrière refuse de rétablir `NOT NULL` si des matières sans coefficient/enseignant existent.

## 5. Couverture de l'import (fichier `glsi_fiches_matieres.json`)

Données extraites **par script** des trois fiches puis recoupées avec les documents (existence du titre, crédits par UE, semestre, coefficients d'ECUE vs coefficient d'UE, totaux horaires). Les valeurs douteuses sont à NULL ou accompagnées d'un code d'anomalie.

| | Attendu | Dans le fichier |
|---|---|---|
| Programmes (brouillons, sans spécialité ni année) | 3 (L1, L2, L3) | 3 |
| UE | 28 | 28 (14 « vérifiées », 14 « à confirmer ») |
| ECUE | 57 | 57 (37 « vérifiés », 20 « à confirmer ») |
| Évaluations | | 40 `verifie` (30/70) · 6 `non_confirme` (20/80, 100 %) · 2 `incomplet` (UET110) · 9 `absent` |
| Semestre 6 | — | **non créé** (absent des documents) |

Intégralité détaillée : `docs/ACADEMIC_IMPORT_REVIEW.md` (UEF330 et UEF530 contradictoires conservés tels quels et signalés ; coefficients absents à NULL ; heures TD/TP de UEF410 à NULL ; codes dupliqués conservés ; titres §3.1 et annexes conservés séparément).

Règles d'identité : programme par `reference_import`, UE par `(programme, code)`, configuration par `(UE, ordre)`, matière par `import_key` stable. Une matière **non importée** de même intitulé n'est jamais fusionnée : l'ECUE est exclu et signalé. Un programme déjà validé n'est pas modifié ; un enregistrement existant n'est jamais écrasé (divergences signalées).

Écart connu avec l'énoncé : « les titres incohérents entre sections et annexes ne sont pas résolus » — la **matière** porte l'intitulé du §3.1 (avec correction des seuls artefacts d'espacement dus à la conversion Markdown : `recherchemultimédia`, `applicationsréparties`, `environnementprofessionnel`, `(CertificationISTQB)`, `artificielle(Programmation`, `informatique,protection`) ; les coquilles du document (`Algoritmique`, `Projet fedéré (methode Agile)`) sont **conservées**. Voir D14.

## 6. Tests écrits (non exécutés)

143 tests Pest ajoutés (aucun test existant modifié) :

| Fichier | Tests | Contenu |
|---|---|---|
| `tests/Unit/Academique/CentiemesTest`, `NiveauTest`, `DonneesOfficiellesTest` | 3 + 4 + 9 | arithmétique décimale, niveaux/semestres, cohérence du fichier de données (28/57, pas d'année, pas de S6, NULL pour l'inconnu, somme = 100, statuts) |
| `SchemaAcademiqueTest` | 20 | contraintes CHECK/UNIQUE/FK en base, NULL ≠ 0, décimaux, chevauchement (si `btree_gist`) |
| `ModelesAcademiquesTest` | 8 | relations, réutilisation d'une matière, enseignants par année, notes, classes |
| `RegleEvaluationServiceTest` | 13 | 2/3 composantes, 100 %, décimaux, total ≠ 100, poids invalides, statuts, verrouillage par les notes |
| `MoyenneEcueServiceTest` | 10 | 30/70, 20/80, 100 %, bornes 0 et 20, exactitude `11.563411`, note manquante, règle non calculable |
| `AffectationEnseignantServiceTest` | 17 | dates, chevauchements, remplacement, historique, enseignant inactif |
| `ProgrammeServiceTest` | 12 | brouillon, validation, semestre/niveau, crédits/coefficients/heures, verrouillage, classes |
| `NoteContexteAcademiqueTest` | 7 | contexte d'une note, programme brouillon refusé, compatibilité `MoyenneService` |
| `ImportProgrammeOfficielTest` | 22 | 28/57, idempotence, NULL conservés, doublons de codes, divergences, dry-run, fichiers corrompus |
| `ProgrammeApiTest`, `AffectationApiTest` | 11 + 7 | API, autorisations (invité 401, étudiant/enseignant 403), compatibilité de l'API Matière |

Non couvert : concurrence réelle (deux transactions simultanées), déclencheur SQL de somme (non créé), `btree_gist` absent (test ignoré avec `markTestSkipped` si l'extension n'est pas installée).

## 7. Tests exécutés et leurs résultats

**Aucun.** Seules ont été exécutées des vérifications hors PHP : recoupement du fichier de données (script Python), équilibre syntaxique des 76 fichiers PHP modifiés ou ajoutés (0 problème), et `git apply --check` (§9). Tests existants à relancer : `MatiereApiTest`, `MatiereAuthorizationTest`, `MatiereIntegrityTest`, `MoyenneServiceTest`, `TypeNoteTest`, `Etudiant*` et Auth.

## 8. Limites connues et risques

1. **Code non exécuté** : des erreurs d'exécution sont possibles. Points à surveiller en premier : comportement de `Carbon::hasFormat` sur les dates impossibles, chaînage `->not->toHaveKey()` Pest, `whenLoaded` avec relation nulle, SQLSTATE exacts (23001/23505/23514/23P01), nommage des routes.
2. **Somme des poids = 100** garantie par le service et revérifiée à chaque calcul, mais pas par un déclencheur SQL (D16).
3. **Chevauchement des affectations** garanti en base seulement si `btree_gist` est installable avec les droits de l'utilisateur de migration ; sinon verrou + vérification applicative (une écriture SQL directe peut contourner).
4. **Compatibilité semestre/niveau** et **contexte de note** vérifiés en service, pas par contrainte inter-tables.
5. `matieres.coefficient` / `enseignant_id` nullables : l'API legacy les exige toujours à la création ; une matière officielle apparaît avec `coefficient: null` et `enseignant: null` dans `/api/matieres`.
6. `DatabaseSeeder` appelle toujours `ScolariteSeeder` (données de démonstration, non modifié) : ne pas l'exécuter en production ; l'import officiel est une commande distincte.
7. Contexte d'un étudiant = classe **actuelle** (D08) : tant qu'aucune table d'inscriptions n'existe, changer un étudiant de classe change le contexte des **nouvelles** notes (les anciennes gardent leur `programme_matiere_id`).
8. Le dépôt tracke `.env.testing` (mot de passe de base) malgré `.gitignore` ; non modifié, à traiter séparément.

### Schéma proposé pour D08 (non implémenté)

`inscriptions(id, etudiant_id FK, programme_id FK, classe_id FK nullable, date_debut, date_fin nullable, statut, timestamps)` ; contrainte d'exclusion « une seule inscription active par étudiant » (même technique que les affectations) ; `notes.inscription_id` optionnel ; `NoteService` lirait l'inscription en vigueur à la date de la note. Décisions requises : règles de passage L1→L2→L3, redoublement, changement de spécialité (D08).

## 9. Application du patch

```bash
git rev-parse HEAD                       # doit afficher 50044d08d4585ca11a9a433ddb0734dbf83d8451 (ou un descendant sans conflit)
git apply --check academic-subjects-module.patch   # si docs/ACADEMIC_SUBJECTS_AUDIT.md existe déjà chez vous (livré lors de la phase d'audit), déplacez-le d'abord : le patch en apporte une version avec errata
git apply academic-subjects-module.patch   # sans commit ; conserve vos modifications locales
git status --short                         # vérifier : 81 fichiers touchés en plus de vos propres modifications
```

`git apply` n'écrase pas vos fichiers modifiés localement : si l'un d'eux entre en conflit (aucun attendu), il est refusé en entier.

## 10. Étapes de vérification recommandées

```bash
# 1. Sur la base de TEST uniquement (.env.testing, base *_test) :
php artisan test --compact --filter=Academique
php artisan test --compact                   # suite complète (régression)
# 2. Sur la base de développement (migrations additives) :
php artisan migrate
# 3. Import (simulation puis réel) et rapport de revue :
php artisan academic:import --dry-run --report=storage/app/rapport-import.md
php artisan academic:import
```

## 11. Décisions en attente

D01 à D17 : voir `docs/ACADEMIC_SUBJECTS_PENDING_DECISIONS.md`. Les plus bloquantes : **D01** (année), **D02** (types de note ↔ composantes), **D03-D04** (formules et validation), **D06** (spécialité), **D07** (options), **D15** (pondérations des langues).
