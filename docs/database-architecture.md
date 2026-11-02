# Architecture de la base de données – Gestion d'étudiants et de notes

> Document décrivant le schéma **tel qu'implémenté** dans `database/migrations/2026_11_02_1*`.
> État de vérification : migrations et tests **écrits mais non exécutés** au moment de la rédaction
> (environnement sans PHP ni PostgreSQL). Voir §14 pour les commandes de vérification.

## 1. Vue d'ensemble

SGBD cible : **PostgreSQL 16** (seul moteur supporté pour les tables du domaine : index d'unicité
sur `lower(...)` et contraintes `CHECK`). Cinq tables métier s'ajoutent aux tables du framework
(`users`, `password_reset_tokens`, `sessions`, `cache*`, `jobs*`, `failed_jobs`), qui sont conservées telles quelles.

```mermaid
erDiagram
    CLASSES ||--o{ ETUDIANTS : "contient"
    ENSEIGNANTS ||--o{ MATIERES : "enseigne"
    ETUDIANTS ||--o{ NOTES : "obtient"
    MATIERES ||--o{ NOTES : "est évaluée par"

    CLASSES {
        bigint id PK
        varchar30 code UK "unique, insensible à la casse"
        varchar100 nom
        boolean actif "défaut true"
        timestamps created_at_updated_at
    }
    ENSEIGNANTS {
        bigint id PK
        varchar100 nom
        varchar100 prenom
        varchar255 email UK "unique, insensible à la casse"
        boolean actif "défaut true"
        timestamps created_at_updated_at
    }
    ETUDIANTS {
        bigint id PK "identifiant unique"
        bigint classe_id FK "RESTRICT"
        varchar100 nom
        varchar100 prenom
        varchar255 email UK "unique, insensible à la casse"
        timestamps created_at_updated_at
    }
    MATIERES {
        bigint id PK
        varchar150 intitule UK "unique, insensible à la casse"
        numeric_4_2 coefficient "CHECK > 0"
        bigint enseignant_id FK "RESTRICT"
        timestamps created_at_updated_at
    }
    NOTES {
        bigint id PK
        bigint etudiant_id FK "RESTRICT"
        bigint matiere_id FK "RESTRICT"
        numeric_4_2 valeur "CHECK 0..20"
        varchar10 type "CHECK DS, EXAMEN, TP"
        timestamps created_at_updated_at
    }
```

## 2. Tables et responsabilités

| Table | Responsabilité |
|---|---|
| `classes` | Groupes d'étudiants (code + nom), désactivables (`actif`). |
| `enseignants` | Identité des enseignants, désactivables (`actif`). |
| `etudiants` | Dossier d'un étudiant, rattaché à une classe. |
| `matieres` | Intitulé, coefficient, enseignant responsable. |
| `notes` | Une évaluation d'un étudiant dans une matière (valeur + type). |

Ordre de création : `classes` → `enseignants` → `etudiants` → `matieres` → `notes`.

## 3. Colonnes et types

- Clés : `bigint` auto-incrémenté (`id`), clés étrangères `bigint unsigned` non nulles.
- Texte : `varchar` bornés ; aucun JSON.
- `coefficient`, `valeur` : `numeric(4,2)` (exact, jamais `float`).
- `type` : `varchar(10)` + `CHECK`, et enum PHP `App\Enums\TypeNote` côté application.
- Toutes les colonnes métier sont `NOT NULL`. `created_at`/`updated_at` sont nullables (convention Laravel).

## 4. Clés et cardinalités

| Relation | Cardinalité | Clé étrangère | ON DELETE / ON UPDATE |
|---|---|---|---|
| classe → étudiants | 1,N | `etudiants.classe_id → classes.id` | RESTRICT / RESTRICT |
| enseignant → matières | 1,N | `matieres.enseignant_id → enseignants.id` | RESTRICT / RESTRICT |
| étudiant → notes | 1,N | `notes.etudiant_id → etudiants.id` | RESTRICT / RESTRICT |
| matière → notes | 1,N | `notes.matiere_id → matieres.id` | RESTRICT / RESTRICT |

Une matière a **un seul** enseignant ; un enseignant peut en avoir plusieurs (pas de table pivot : rien
dans le besoin ne le justifie).

## 5. Contraintes d'unicité

| Contrainte (index) | Portée |
|---|---|
| `classes_code_lower_unique` | `lower(classes.code)` |
| `enseignants_email_lower_unique` | `lower(enseignants.email)` |
| `etudiants_email_lower_unique` | `lower(etudiants.email)` |
| `matieres_intitule_lower_unique` | `lower(matieres.intitule)` |

Aucune unicité sur `notes(etudiant_id, matiere_id)` ni `(…, type)` : plusieurs notes par matière sont
autorisées (hypothèse H3). L'identifiant d'un étudiant est sa clé primaire.

## 6. Contraintes CHECK

`notes_valeur_entre_0_et_20` (`valeur >= 0 AND valeur <= 20`) ; `notes_type_valide`
(`type IN ('DS','EXAMEN','TP')`) ; `matieres_coefficient_positif` (`coefficient > 0`) ; et des contraintes
`*_non_vide` (`btrim(col) <> ''`) sur `nom`, `prenom`, `email`, `code`, `intitule`.

## 7. Stratégie d'index

| Index | Requêtes servies |
|---|---|
| `etudiants(classe_id, nom, prenom)` | Étudiants d'une classe triés ; contrôle FK à la suppression d'une classe ; classement. |
| `notes(etudiant_id, matiere_id)` | Notes d'un étudiant (avec ou sans matière) ; moyennes. |
| `notes(matiere_id)` | Notes d'une matière ; contrôle FK à la suppression d'une matière. |
| `matieres(enseignant_id)` | Matières d'un enseignant ; contrôle FK à la suppression d'un enseignant. |
| index `lower(...)` uniques (§5) | Contrôle d'unicité ; recherche exacte insensible à la casse. |

Pas d'index sur `valeur` ni `type` (aucune requête ne filtre dessus à ce stade). Une recherche par nom
partiel (`ILIKE '%…%'`) n'est pas servie par un index btree ; à traiter (`pg_trgm`) si les volumes le demandent.

## 8. Politique de suppression

`RESTRICT` partout : on ne supprime pas un étudiant ayant des notes, une matière ayant des notes, un
enseignant ayant des matières, ni une classe ayant des étudiants. Pour retirer un enseignant ou une
classe de l'usage courant, on passe `actif` à `false` (scopes `actifs()` / `actives()`). Aucun `CASCADE`.

> Écart assumé avec le cahier des charges §6.2, qui proposait une suppression en cascade des notes d'un étudiant.

## 9. Règles garanties par la base

Unicité (§5) ; notes entre 0 et 20 ; coefficient > 0 ; types de note contrôlés ; notes orphelines
impossibles ; matière sans enseignant impossible ; étudiant sans classe impossible ; champs texte
obligatoires non vides ; suppressions protégées (§8).

## 10. Règles garanties par l'application

Format de l'e-mail ; messages d'erreur et codes HTTP (400/404/422, à trancher) ; normalisation des
saisies (`TypeNote::fromInput`) ; calcul des moyennes, mentions, statuts, classement (`MoyenneService`).
Les Form Requests / contrôleurs ne font pas encore partie de ce périmètre.

## 11. Stratégie de calcul des moyennes

Rien de calculé n'est stocké. `App\Services\MoyenneService` :

1. moyenne d'une matière = moyenne arithmétique de toutes ses notes (tous types confondus) ;
2. moyenne générale = Σ(moyenne matière × coefficient) / Σ coefficients, sur les matières notées ;
3. arrondie à 2 décimales ; mention et statut évalués sur cette valeur arrondie (valeur affichée = valeur évaluée) ;
4. seuils dans `config/scolarite.php` : < 10 Ajourné sans mention ; ≥ 10 Admis/Passable ; ≥ 12 Assez bien ; ≥ 14 Bien ; ≥ 16 Très bien ;
5. étudiant sans note : aucune moyenne (`null`) ;
6. classement d'une classe : ex æquo au même rang (1, 1, 3), étudiants sans note exclus.

Une pondération DS/EXAMEN/TP ultérieure ne touchera que `moyenneMatiere()` ; le schéma n'a pas à changer.

## 12. Ambiguïtés et hypothèses

- « Passable » à partir de 10 : reprise de la proposition RG7 du cahier des charges (non listée dans la décision de l'équipe).
- Évaluation des seuils sur la moyenne arrondie (9,996 → 10,00 → Admis) : choix de conception à confirmer.
- `enseignants.email` (obligatoire, unique) : ajouté pour identifier un enseignant ; non exigé par le sujet.
- Pas de matricule étudiant distinct de `id` : le besoin ne le demande pas.
- Le schéma ne gère ni année universitaire ni semestre (limite connue, CDC §13.2) : une moyenne couvre toutes les notes de l'étudiant.
- Contrat HTTP (400 vs 422, PUT/DELETE avec ou sans `{id}`) : hors périmètre base de données.

## 13. Fichiers

Migrations : `2026_11_02_100000_create_classes_table`, `…100100_create_enseignants_table`,
`…100200_create_etudiants_table`, `…100300_create_matieres_table`, `…100400_create_notes_table`.
Les migrations lèvent une exception explicite si le moteur n'est pas PostgreSQL (aucune contrainte n'est affaiblie en silence).

## 14. Initialisation, rollback et vérification

```bash
# prérequis : PHP 8.3+, Composer, extension pdo_pgsql, PostgreSQL
createdb gestion_etudiants && createdb gestion_etudiants_test
cp .env.example .env            # renseigner DB_USERNAME / DB_PASSWORD
composer install && php artisan key:generate
php artisan migrate --seed      # base de développement (jamais migrate:fresh sur une base utile)
php artisan migrate:rollback --step=5   # retire les 5 tables du domaine, conserve users/sessions/cache/jobs
```

Tests (la base de test doit se terminer par `_test`, sinon `tests/bootstrap.php` refuse de démarrer, car
`RefreshDatabase` exécute `migrate:fresh`) :

```bash
DB_DATABASE=gestion_etudiants_test DB_USERNAME=postgres DB_PASSWORD=… php artisan test
vendor/bin/pint --test && vendor/bin/phpstan analyse
```

Migration d'un jeu de données existant : sans objet à ce jour (aucune table du domaine n'existait). Si
des étudiants existent déjà avec une colonne `classe` en texte, il faudra créer les `classes` correspondantes,
renseigner `classe_id`, puis supprimer l'ancienne colonne, dans cet ordre.
