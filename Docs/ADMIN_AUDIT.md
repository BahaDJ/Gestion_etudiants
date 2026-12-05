# Audit de l'interface d'administration

> Date : 2026-12-04. Périmètre : toutes les pages accessibles au rôle `admin` (routes `routes/web.php`, groupe `role:admin`) et le shell applicatif.
> Méthode : lecture du code (pages Livewire, services, Form Requests, Policies), exécution de la suite de tests (487 tests, tous verts au départ), et **rendu réel** de chaque page (HTML produit par l'application avec les données de démonstration `ScolariteSeeder`, capturé en clair et en sombre avec Chrome headless et le CSS servi par Vite).
> Limite de la vérification visuelle : les captures sont statiques (pas de JavaScript Livewire actif) ; les interactions (modales, menus, saisie) sont vérifiées par les tests Livewire, pas visuellement.

Statuts : **COMPLETE** · **PARTIAL** · **MISSING** · **BROKEN** · **NEEDS_IMPROVEMENT**. Priorités : Critical · High · Medium · Low.

## Synthèse

Le socle fonctionnel est solide : toutes les pages utilisent les vraies données via les services (`app/Services`), aucune donnée factice n'est affichée, chaque action Livewire est protégée par `Gate::authorize`, la validation est centralisée dans les Form Requests, les suppressions passent par une confirmation, les états vides, de chargement et d'erreur existent. Les problèmes relevés sont surtout **transverses** (langue, mise en page des tableaux, identité visuelle) et **un vrai défaut de workflow** (sélection d'étudiant limitée à 500).

| # | Constat | Statut initial | Priorité | Résolution |
|---|---|---|---|---|
| G1 | Messages de validation en anglais dans des formulaires français | BROKEN | High | Corrigé |
| G2 | Pagination en anglais, tronquée à droite, doublon du compteur | BROKEN | High | Corrigé |
| G3 | Cellules de tableau collées au bord des cartes | NEEDS_IMPROVEMENT | High | Corrigé |
| N1 | Saisie et filtre de notes limités aux 500 premiers étudiants | PARTIAL | High | Corrigé |
| G4 | Palette pâle : fond blanc pur, gris neutres, faible hiérarchie | NEEDS_IMPROVEMENT | High | Corrigé (design system) |
| D1 | Tableau de bord sans indicateurs « à traiter » | NEEDS_IMPROVEMENT | Medium | Corrigé |
| G5 | Couleurs de bordure / texte codées en dur dans chaque page | NEEDS_IMPROVEMENT | Medium | Corrigé |
| G6 | Logo du starter kit Laravel utilisé comme logo de l'application | NEEDS_IMPROVEMENT | Low | Corrigé |
| G7 | En-tête mobile sans nom d'application | NEEDS_IMPROVEMENT | Low | Corrigé |
| A1 | Gestion des utilisateurs / rôles sans interface | MISSING | Medium (décision requise) | Bloqué : décision |
| A2 | Classes et enseignants sans pages de gestion | MISSING | Medium (décision requise) | Bloqué : décision |

## A. Tableau de bord — `resources/views/pages/dashboard.blade.php`

| Élément | Statut | Preuve | Problèmes / améliorations |
|---|---|---|---|
| Compteurs (étudiants, matières, classes, programmes, notes) | COMPLETE | `StatistiquesService::tableauDeBord()` (agrégats SQL), test `NavigationTest` « shows the dashboard counters » | — |
| Notes par type, effectif par classe | COMPLETE | barres avec `role="img"` + `aria-label` | Les deux graphiques utilisent la même couleur que tout le reste ; pas de hiérarchie. |
| Dernières notes | COMPLETE | `notesRecentes(6)` | Tableau collé aux bords (G3). |
| Indicateurs d'action | **NEEDS_IMPROVEMENT** (D1) | absent | Un administrateur n'a aucune vue de ce qui demande une action : matières **sans coefficient** (exclues des moyennes, `MoyenneService`), étudiants **sans aucune note**, programmes **non validés**. Ces trois chiffres sont des `COUNT` simples. Priorité Medium. |
| Accès non-admin | COMPLETE | callout « Accès restreint », test dédié | — |
| Encadré « Indicateurs volontairement absents » | COMPLETE | conforme à D02–D08 | — |
| Fil d'Ariane réduit à « Accueil » | NEEDS_IMPROVEMENT | `x-ui.page-header` sans miettes | Bruit visuel inutile sur la page d'accueil. Low. |

Dépendances / risques : ajouter des compteurs à `StatistiquesService` modifie la réponse de `GET /api/statistiques` (ajout de clés uniquement : non cassant, à documenter).

## B. Étudiants — `pages/etudiants/index.blade.php`, `show.blade.php`

| Élément | Statut | Preuve |
|---|---|---|
| Liste paginée, tri, taille de page | COMPLETE | `EtudiantService::paginer`, tris limités à `IndexEtudiantRequest::TRIS_AUTORISES` |
| Recherche (nom, prénom, e-mail, classe, ILIKE) et filtre par classe, persistés dans l'URL | COMPLETE | `#[Url]`, tests `EtudiantsPageTest` |
| Création / modification (modale) | COMPLETE | règles de `Store/UpdateEtudiantRequest` via `ReglesFormulaire` ; e-mail unique insensible à la casse (index `lower(email)`) |
| Suppression | COMPLETE | modale de confirmation, refus si l'étudiant a des notes (`EtudiantNonSupprimableException`), cas « déjà supprimé » géré |
| Profil (moyenne pondérée, mention, statut, notes) | COMPLETE | calcul unique `ResultatEtudiantService` |
| États vide / aucun résultat / chargement | COMPLETE | `x-ui.empty-state`, `wire:loading` |
| Messages d'erreur de formulaire | **BROKEN** (G1) | « The nom field is required. » (vérifié) |
| Pagination | **BROKEN** (G2) | capture : « Showing… » tronqué |
| Mise en page tableau | NEEDS_IMPROVEMENT (G3) | capture : première colonne collée au bord |

## C. Matières — `pages/matieres/index.blade.php`, `show.blade.php`

| Élément | Statut | Preuve |
|---|---|---|
| Liste, recherche, filtre par enseignant, tri, pagination | COMPLETE | `MatiereService::paginer`, `MatieresPageTest` |
| Création / modification : intitulé (normalisé, unique), coefficient (> 0, 2 décimales), enseignant responsable actif | COMPLETE | `StoreMatiereRequest` |
| Coefficient manquant signalé | COMPLETE | badge « Non défini », exclusion signalée dans le profil étudiant |
| Suppression avec confirmation, refusée si notes | COMPLETE | `MatiereNonSupprimableException` |
| Détail : programmes rattachés, lien vers les notes filtrées | COMPLETE | — |
| Affectation d'enseignants par programme | COMPLETE | modale `programmes/affectations.blade.php` (historique, remplacement daté) |
| Champs `actif`, `code`, `description` | PARTIAL (volontaire) | affichés, non modifiables : ils proviennent de l'import officiel (`ImportProgrammeOfficielService`). À ne pas exposer sans décision. |
| G1, G2, G3 | voir transverses | — |

## D. Notes et résultats — `pages/notes/index.blade.php`, `form.blade.php`

| Élément | Statut | Preuve |
|---|---|---|
| Saisie / modification / suppression | COMPLETE | `NoteService`, Policies, confirmation, événement `note-enregistree` qui rafraîchit liste et profil |
| Types DS / EXAMEN / TP | COMPLETE | `TypeNote` |
| Bornes 0–20, 2 décimales | COMPLETE | `StoreNoteRequest`, validation au blur |
| Contexte programme (matières du programme de la classe, programme VALIDE exigé) | COMPLETE | avertissement si programme non validé |
| Étudiant et matière immuables | COMPLETE | bloc lecture seule en édition |
| Moyennes pondérées, mention, statut | COMPLETE | `ResultatEtudiantService` → `MoyenneService` (centièmes exacts) |
| **Choix de l'étudiant** (formulaire et filtre) | **PARTIAL** (N1) | `Etudiant::query()->limit(500)` dans `form.blade.php` et `index.blade.php` : au-delà de 500 étudiants, les suivants **ne peuvent pas être choisis** depuis la page Notes ni filtrés ; une liste de 500 options est de toute façon inutilisable. Priorité **High** : une faculté dépasse facilement 500 étudiants. |
| Messages d'erreur | BROKEN (G1) | « The note field must not be greater than 20. » (vérifié) |

Dépendance : la correction de N1 réutilise la recherche existante `EtudiantService::appliquerRecherche` (même sémantique que la page Étudiants) ; ajout d'un filtre `search` à `NoteService::paginer` / `IndexNoteRequest` (ajout non cassant à l'API).

## E. Administration et autres modules

| Élément | Statut | Preuve / commentaire |
|---|---|---|
| Programmes : catalogue, filtres, détail par semestre / UE / ECUE, anomalies, règles d'évaluation | COMPLETE | `ProgrammeService`, `ProgrammesPageTest` |
| Validation / création de programme | MISSING (volontaire) | bloqué par D01 et D17 (`docs/ACADEMIC_SUBJECTS_PENDING_DECISIONS.md`) |
| Contrôle d'accès | COMPLETE | `role:admin` sur web et API + Policies ; tests 403 pour `enseignant` / `etudiant`, redirection invités ; inscription publique désactivée (`config/fortify.php`) |
| Gestion des utilisateurs (comptes, rôles) | **MISSING** (A1) | seule la commande `user:create-admin` existe. Exposer la création de comptes et l'attribution de rôles est un changement de sécurité et dépend de D09 (lien Enseignant ↔ User). **Décision requise, non implémenté.** |
| Classes, enseignants | **MISSING** (A2) | API en lecture seule (`ClasseController`, `EnseignantController`), aucune page ; la carte « Classes » du tableau de bord n'a pas de destination. Les classes sont liées aux programmes (D01) : **décision requise**. |
| Paramètres (profil, sécurité, apparence) | COMPLETE | starter kit, laissé en anglais conformément à `CLAUDE.md` |

## F. Interface globale

| Élément | Statut | Preuve / commentaire |
|---|---|---|
| Langue de validation (G1) | **BROKEN** | `APP_LOCALE=en`, aucun fichier `lang/` : toute règle sans message personnalisé produit une phrase anglaise. |
| Pagination (G2) | **BROKEN** | composant `flux:pagination` en anglais (`__('Showing')`), placé dans un pied de carte en `justify-between` à côté d'un compteur doublon : tronqué (capture `etudiants`). |
| Tableaux (G3) | NEEDS_IMPROVEMENT | Flux applique `first:ps-0 last:pe-0` : dans une carte, la première et la dernière colonne touchent la bordure (toutes les listes, tableau de bord, profil). En-têtes de colonnes sans fond, peu distincts. |
| Palette / hiérarchie (G4) | NEEDS_IMPROVEMENT | fond `bg-white`, cartes blanches, barre latérale `zinc-50` : les surfaces se confondent ; titres de section en `font-medium`, même poids que le texte ; une seule couleur (bleu saturé `#274bd4`) pour tout. |
| Couleurs codées en dur (G5) | NEEDS_IMPROVEMENT | `border-zinc-200 … dark:border-zinc-700` répété dans 12 barres d'outils / pieds de carte, `text-zinc-500` dans les listes de définitions. |
| Logo (G6) | NEEDS_IMPROVEMENT | `app-logo-icon` est le logo Laravel. |
| En-tête mobile (G7) | NEEDS_IMPROVEMENT | seulement le bouton menu et l'avatar. |
| Navigation latérale | COMPLETE | groupes Pilotage / Gestion / Académique, état actif, réservée aux admins. |
| Toasts, modales, confirmations | COMPLETE | `flux:toast` persistant, `x-ui.confirm-modal`, boutons désactivés pendant l'envoi (`wire:loading.attr`). |
| Accessibilité | COMPLETE pour l'essentiel | boutons icône avec `aria-label`, champs de filtre avec `aria-label`, barres avec texte alternatif, focus visible sur les champs, `lang="fr"`. Les notes rouge/vert portent aussi la valeur chiffrée (la couleur n'est pas la seule information). |
| Thème sombre | COMPLETE | préférence « Apparence » ; les deux thèmes sont rendus correctement (captures). |
| Responsive | COMPLETE pour l'essentiel | colonnes secondaires masquées (`hidden md:table-cell`), grilles adaptatives, défilement horizontal des tableaux. |

## Hors périmètre (décisions académiques ouvertes)

Moyennes d'UE / semestre / année, validation académique, mentions officielles, moyenne de classe, classements, exports CSV/PDF, relevés : non implémentés volontairement (D02–D08). L'interface ne doit pas les simuler.

## Après correction (2026-12-04)

Détail des changements : `docs/ADMIN_IMPLEMENTATION_PLAN.md`. Vérifié par la suite de tests (490 verts, dont les nouveaux tests du tableau de bord et de la recherche d'étudiants) et par de nouvelles captures en clair, en sombre et en largeur mobile (500 px).

Constats ouverts hors périmètre de ce chantier :

- **PHPStan** (`composer types:check`) : 13 erreurs préexistantes dans des fichiers en cours de développement non modifiés ici (`CreateAdminUser`, `AffectationEnseignantController`, `AffectationEnseignantService`, `NoteResource`, `ReglesFormulaire`, signatures de `EtudiantService::paginer`, `MatiereService::paginer`, `NoteService::paginer`). Sur ce poste, l'analyse demande aussi `--memory-limit=1G`. `composer test` échouera tant qu'elles ne sont pas corrigées.
- **A1, A2** : en attente de décision (voir plan, phase 9).
