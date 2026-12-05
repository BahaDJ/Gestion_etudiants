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
