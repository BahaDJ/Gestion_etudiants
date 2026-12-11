# Notes, résultats et listes de référence (API)

Toutes les routes sont sous `/api`, protégées par la session (garde `web`, cookie + en-tête `X-XSRF-TOKEN`),
`auth` et le middleware `permission` (au moins une permission d'administration, voir `SECURITY_AND_PERMISSIONS.md`), puis par une Policy (permission et périmètre). Réponses d'erreur : 401, 403, 404 `{message}`,
409 `{message}` (suppression bloquée), 422 `{message, errors}` (validation).

## Décision d'architecture : un seul calcul

| Sujet | Décision |
|---|---|
| Chemin de référence d'une note | `programme_matiere_id` : `NoteService::enregistrer` (classe de l'étudiant rattachée à un programme **validé**, matière appartenant à ce programme). |
| Chemin historique (D11) | `matiere_id` seul : `NoteService::enregistrerHistorique`, **uniquement** si la classe de l'étudiant n'a pas de programme. Un même étudiant ne peut donc pas avoir des notes saisies par deux chemins. |
| Calcul des résultats | `ResultatEtudiantService` est le **seul** point d'entrée. Il délègue à `MoyenneService` (inchangé). Aucun calcul en JavaScript. |
| Moyenne d'une matière | Moyenne arithmétique de ses notes (DS, EXAMEN, TP confondus). |
| Moyenne générale | Moyenne des matières pondérée par `matieres.coefficient`. |
| Mention / statut | Seuils de `config/scolarite.php` (admission 10 ; 12, 14, 16). `mention_officielle` vaut toujours `false` (D05). |
| Matière sans coefficient (matières officielles, D10) | Non comptée dans la moyenne, signalée dans `avertissements`. Jamais traitée comme 0 en silence. |
| Code HTTP d'une note invalide | **422** (convention Laravel du projet) ; le sujet mentionne 400. Décision documentée, contrat inchangé. |
| Non implémenté volontairement | Moyennes d'UE / semestre / année (D03), validation académique (D04), mentions officielles (D05), moyenne de classe, classement : bloqués par des décisions académiques. |

## Endpoints ajoutés

| Méthode | URL | Rôle |
|---|---|---|
| GET | `/api/notes` | Liste paginée. Filtres : `search` (nom, prénom, e-mail ou code de classe de l'étudiant, ≤ 100 caractères), `etudiant_id`, `matiere_id`, `programme_matiere_id`, `type` (DS, EXAMEN, TP), `sort_by` (id, valeur, type, etudiant_id, matiere_id, created_at), `sort_dir`, `per_page` (≤ 100), `page`. |
| POST | `/api/notes` | Corps : `etudiant_id`, `type`, `valeur` (0 à 20, 2 décimales), et **un seul** de `programme_matiere_id` / `matiere_id`. → 201. |
| GET | `/api/notes/{id}` | Détail. |
| PUT, PATCH | `/api/notes/{id}` | `valeur` et `type` uniquement (PUT : les deux ; PATCH : au moins un). L'étudiant et la matière sont figés. |
| DELETE | `/api/notes/{id}` | → 204. |
| GET | `/api/etudiants/{id}/notes` | Notes d'un étudiant (mêmes filtres et pagination). |
| GET | `/api/etudiants` | Paramètre ajouté (optionnel, booléen) : `sans_note=1` ne liste que les étudiants sans aucune note ; se combine avec `search`, `classe_id`, le tri et la pagination existants. |
| GET | `/api/etudiants/{id}/moyenne` | `etudiant`, `matieres[]` (coefficient, moyenne, notes), `moyenne_generale`, `mention`, `statut`, `mention_officielle`, `avertissements[]`. |
| GET | `/api/classes` | Liste non paginée (`id, code, nom, actif, programme_id`), filtre `actif`. |
| GET | `/api/enseignants` | Liste non paginée (`id, nom, prenom, actif`), filtre `actif`. Aucun e-mail exposé. |
| GET | `/api/statistiques` | Compteurs (étudiants, matières, classes, programmes, notes par type, effectif par classe, points à traiter `a_traiter` : matières sans coefficient, étudiants sans note, programmes en brouillon ; 5 notes récentes) calculés par agrégats SQL. |

| GET | `/api/programmes` | Paramètres ajoutés (optionnels) : `search` (spécialité ou intitulé source, ≤ 100 caractères) et `annee_universitaire_id`. Aucune route d'écriture du contenu d'un programme (l'éditeur de brouillon est une page). |
| POST | `/api/programmes/{id}/statut` | Cycle de vie (D17) : `statut` (cible), `motif` (obligatoire pour `a_corriger`). Transition impossible → 422. |
| POST | `/api/programmes/{id}/duplication` | `annee_universitaire_id` (année active), `specialite_id` facultatif → 201, nouveau brouillon. |
| GET | `/api/programmes/{id}/journal` | Journal d'audit du programme (`action`, `auteur` = nom, `details`, `date`). |
| GET, POST | `/api/etudiants/{id}/inscriptions` | Historique d'inscription (D08) ; création : `classe_id`, `annee_universitaire_id`, `date_debut`, `motif` (`programme_id` et `statut` interdits) → 201. |
| POST | `/api/inscriptions/{id}/cloture` | `statut` = `terminee` ou `annulee`, `motif`. |
| POST | `/api/classes` | Création : `code`, `nom`, `programme_id` (facultatif, programme validé) ; `actif` interdit → 201 avec `effectif` et `inscriptions_actives`. |
| GET | `/api/classes/{id}` | Détail avec `effectif` et `inscriptions_actives`. |
| PUT, PATCH | `/api/classes/{id}` | `code`, `nom`, `programme_id` ; changement de programme refusé (422) si la classe a des étudiants ou des inscriptions. Aucune route DELETE. |
| POST | `/api/classes/{id}/statut` | `actif` (booléen) : archive (refusé, 422, s'il reste des inscriptions actives) ou réactive. |
| POST | `/api/enseignants` | Création d'une fiche : `nom`, `prenom`, `email` ; `actif` et `user_id` interdits → 201. Aucun compte n'est créé. |
| GET | `/api/enseignants/{id}` | Détail : identité, `email` de la fiche, `compte_lie` (booléen, jamais l'identité du compte), `matieres`, `affectations_en_cours`. |
| PUT, PATCH | `/api/enseignants/{id}` | `nom`, `prenom`, `email`. Ne modifie ni le compte lié ni les affectations. Aucune route DELETE. |
| POST | `/api/enseignants/{id}/statut` | `actif` (booléen) ; désactivation refusée (422) tant qu'une affectation est en cours ou à venir. |
| PUT, DELETE | `/api/enseignants/{id}/compte` | Lier (`user_id`, rôle `enseignant` exigé) / délier un compte (D09). |
| GET | `/api/mes-affectations` | **Rôle `enseignant`** : affectations de l'enseignant connecté uniquement. |

Modification d'un contrat existant : `statut` d'un programme peut désormais valoir aussi `en_revue`, `a_corriger`, `approuve` (ajout, rétrocompatible). Précédemment : `ClasseResource` gagne le champ `programme_id` (ajout, rétrocompatible).

## Vérification (à exécuter dans un environnement PHP 8.4 + PostgreSQL)

```bash
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --force
php artisan test tests/Feature/Note tests/Feature/Reference   # nouveaux tests
php artisan test                                              # suite complète
```

## Cycle de vie des notes : feuilles de notes (2026-12-06)

Une **feuille de notes** (`feuilles_notes`) regroupe une évaluation (type DS/EXAMEN/TP + libellé, unique par matière de programme) ; ses **saisies** (`saisies_notes`) sont les lignes par étudiant : `note` (valeur 0–20, deux décimales), `absent` ou `dispense` (jamais de valeur : CHECK en base). Une ligne absente = « non saisie », jamais zéro.

```
brouillon ──soumettre──▶ soumise ──prendre en revue──▶ en_revue ──approuver──▶ approuvee ──publier──▶ publiee ──verrouiller──▶ verrouillee
    ▲                       │                              │
    └──────renvoyer (motif obligatoire)────────────────────┘
```

- Les brouillons, feuilles soumises et approuvées **n'écrivent rien dans `notes`** : moyennes, résultats et API restent calculés sur les seules notes officielles.
- **Publication** : en une transaction, chaque saisie `note` devient une note officielle via `NoteService::enregistrer` (même contrôle de contexte) avec `notes.feuille_notes_id` ; tout ou rien. Absent et dispensé ne créent pas de note (aucune règle institutionnelle ne les convertit : ils n'entrent donc dans aucune moyenne).
- **Soumission refusée** si une ligne n'est pas saisie, si la classe est vide, ou si la configuration d'évaluation de la matière n'est pas vérifiée à 100 % (`RegleEvaluationService::estCalculable`). Les pondérations sont affichées, jamais appliquées : le rattachement type de note → composante (D02) n'est pas décidé.
- Une note officielle issue d'une feuille ne se modifie ni ne se supprime par `/api/notes` (422) : seulement par une **demande de correction** (`corrections_notes` : valeur avant, valeur proposée, motif, demandeur, décideur, motif de décision). À l'approbation, la saisie et la note officielle sont mises à jour (ou la note retirée pour un absent) ; un conflit (saisie modifiée entre-temps) est refusé.
- Concurrence : chaque transition relit la feuille sous `SELECT … FOR UPDATE` ; index uniques (une saisie par étudiant et feuille, une note officielle par étudiant et feuille, une demande de correction en attente par saisie).
- Journal : `feuille.creee`, `feuille.saisies_enregistrees`, `feuille.statut` (de, vers, motif), `feuille.supprimee`, `feuille.correction_demandee|approuvee|rejetee`.
- Droits : voir `SECURITY_AND_PERMISSIONS.md` § Grade sheets.

### Durcissement (2026-12-06)

- `POST /api/notes` et le formulaire `/notes` refusent `programme_matiere_id` (422) : les notes de matière de programme ne se créent que par publication d'une feuille. `NoteService::enregistrer` exige la feuille, relue sous verrou à l'état « approuvée », et une saisie « note » de même valeur : un appel direct ne peut pas fabriquer de note.
- Toute note rattachée à un programme (publiée ou antérieure au cycle) est en lecture seule pour la gestion directe (`NotePolicy` 403, `NoteService` 422). Le chemin historique (D11) reste modifiable et est journalisé.
- Effectif d'une feuille = étudiants dont la classe **actuelle** suit le programme de la matière (même règle que le contrôle de contexte, D08 en attente). Les saisies d'un étudiant sorti du programme bloquent soumission et approbation jusqu'à leur retrait (« Retirer » dans la feuille).
- Limites : l'effectif ne tient pas compte du statut d'inscription ni d'une inscription par matière (dispenses, redoublants partiels) — aucune donnée ne les décrit ; aucune contrainte en base n'impose `feuille_notes_id` aux notes de programme (garantie applicative).

## Moteur de calcul académique (2026-12-06)

Registre des décisions et sources : `ACADEMIC_DECISION_REGISTER.md`.

- **Entrées** : uniquement les saisies des feuilles `publiee` ou `verrouillee` (`MoteurResultatsService`). Brouillons, feuilles soumises / en revue / approuvées et notes historiques sans programme (D11) sont exclus.
- **Règles** : une version de `regles_academiques` (par année universitaire) ; chaque paramètre absent = non décidé, jamais supposé. Pages : `/regles-academiques` (versions, diagnostic de configuration) et `/programmes/{id}/resultats` (aperçu, simulation avec un brouillon, explications, figeage, recalcul).
- **Niveaux** :
  - ECUE = Σ (moyenne de la composante × poids) / Σ poids des composantes présentes, poids issus de `regles_evaluation` (configuration vérifiée totalisant 100). Moyenne d'une composante = moyenne arithmétique de ses notes (si `combinaison` décidée). Composante sans note ou absence → **incomplet** ; dispense → composante exclue et poids renormalisés seulement si `dispense = exclure_composante`.
  - UE = Σ (ECUE × coefficient ou crédits d'ECUE) / Σ poids ; semestre = Σ (UE × coefficient ou crédits d'UE) / Σ poids ; année = moyenne des semestres à poids égal ou pondérée par leurs crédits.
  - Décision : UE validée si moyenne publiée ≥ seuil ; semestre validé si toutes ses UE le sont, ou par compensation (`semestre`) ; année validée si tous les semestres le sont, ou par compensation (`annee`) ; mention seulement si l'année est validée et que la version définit des mentions.
- **Statuts** : `calcule`, `incomplet` (évaluation manquante), `non_evalue` (aucune note publiée), `non_calculable` (configuration ou règle manquante, UE optionnelle D07) ; décision `validee`, `validee_par_compensation`, `non_validee`, `non_determinee`.
- **Précision** : rationnels exacts (`App\Support\Fraction`, dépassement détecté) ; la moyenne exacte (« num/den ») et la valeur publiée arrondie (décimales et mode de la version) sont toutes deux enregistrées ; aucun arrondi intermédiaire.
- **Résultats officiels** (`resultats_academiques`) : figés par `notes.valider` avec la version **approuvée** ; idempotent ; détail complet (paramètres, arbre, horodatage). Une correction de note approuvée marque les résultats concernés « à recalculer » sans les modifier ; le recalcul est explicite, motivé, journalisé (avant/après) et conserve l'ancien résultat. L'étudiant ne voit que ses résultats figés actifs (`/mes-notes`).

## Contrôle, capitalisation, options, crédits et progression (2026-12-07)

- **Session de contrôle** :
  - Les notes de rattrapage se saisissent sur des feuilles dédiées (`feuilles_notes.session_controle_id`). Une telle feuille :
    - n'est créée qu'en phase « examens » ;
    - est de type EXAMEN ;
    - a pour effectif les seuls inscrits ;
    - suit le même cycle de vie que les autres feuilles.
  - Le moteur (`calculer(..., session: 'controle')`) applique `controle_effet` à la composante `controle_composante`. Un étudiant absent au contrôle suit `controle_absence`.
  - Les résultats de contrôle sont figés à part (`session = 'controle'`). Le résultat principal reste actif et inchangé. `ResultatsAcademiquesService::officiel()` retient le contrôle s'il existe.
  - Page `programmes/{id}/resultats` : sélecteur de session.
- **Capitalisation** :
  - Une capitalisation approuvée valide l'UE cible avec la moyenne exacte d'origine. Le moteur l'explique dans l'arbre de calcul.
  - Une révocation la retire.
  - Dans les deux cas, les résultats figés sont signalés « à recalculer ».
- **Options** : seules les UE choisies et validées entrent dans le calcul. Si le nombre de choix validés n'est pas atteint, le semestre est « non calculable ».
- **Crédits et progression** (`ProgressionService`) :
  - Calculés à partir des seuls résultats officiels.
  - Les crédits sont ceux des UE, jamais leurs coefficients.
  - Statuts : admis, redoublement, contrôle en attente, décision en attente, indéterminé.
  - Une décision n'est effective qu'après confirmation administrative.
- **Pages** :
  - Administration : `programmes/{id}/controle`, `programmes/{id}/options`, `programmes/{id}/progression`.
  - Espace étudiant : `mon-parcours`.
  - `mes-notes` signale les notes de contrôle.
  - Le tableau de bord affiche les compteurs des circuits.

## Stabilisation (2026-12-08)

- **Une feuille de contrôle par élément et par session.**
  - Le service refuse une seconde feuille, sous verrou de la session, et vérifie de nouveau sous ce verrou que la session est en phase d'examens.
  - L'index `feuilles_notes_controle_unique` (migration `2026_12_08_100000`, en attente) empêche aussi les doublons en base.
- **Notes de contrôle et inscriptions.** Le moteur ne lit une note de contrôle que pour un étudiant dont l'inscription à cette épreuve est **active**.
- **Moyenne indicative (chemin historique).** `ResultatEtudiantService` exclut les notes issues de feuilles de contrôle. Une note de rattrapage n'est jamais moyennée avec la note principale ; son effet relève du moteur académique (D-RESIT-02).
- **Résultats périmés.** Plusieurs opérations signalent les résultats figés concernés « à recalculer » :
  - validation ou annulation d'un choix d'option ;
  - décision de capitalisation ;
  - correction de note.

  Tant qu'un résultat officiel utilisé est dans cet état, l'évaluation de progression est « indéterminée ».
- **Pagination.**
  - Les pages Progression, Contrôle et Résultats n'évaluent que les 25 étudiants affichés, avec une recherche par nom, prénom, e-mail ou classe.
  - Le figeage reste une opération sur toute la cohorte, dans une transaction.
