# Plan d'implémentation — interface d'administration

Références : `docs/ADMIN_AUDIT.md` (constats G*, N*, D*, A*), `docs/DESIGN_SYSTEM.md`.
Légende : `[ ]` à faire · `[x]` fait et vérifié (tests + rendu) · `[!]` bloqué.

Ordre adapté de l'audit : les deux défauts BROKEN (langue, pagination) touchent toutes les pages et ont été corrigés avant le design system, lui-même appliqué de façon centralisée (CSS + composants) plutôt que page par page. Les phases Étudiants / Matières n'avaient pas de manque fonctionnel : elles ont été couvertes par le design system.

## Phase 1 — Découverte et audit
- [x] Inventaire des routes, pages, composants, services, Policies, tests (487 tests verts au départ)
- [x] Rendu réel de chaque page admin (clair et sombre) et captures « avant »
- [x] `docs/ADMIN_AUDIT.md`

## Phase 2 — Corrections transverses
- [x] G1 : messages de validation en français — `lang/fr/validation.php`, `APP_LOCALE=fr` (`.env.example`, `phpunit.xml`) ; les pages d'authentification restent en anglais (repli par clé, `lang="en"`)
- [x] G2 : pagination traduite (`lang/fr.json`) ; pied de tableau = composant de pagination seul (`.app-card-footer`), sans compteur doublon

## Phase 3 — Design system (infrastructure)
- [x] Jetons : primaire, secondaire, neutres teintés, surfaces, sémantiques, clair et sombre (`resources/css/app.css`)
- [x] Contrastes mesurés (tous les textes ≥ 4,5:1)
- [x] G3 : tableaux dans les cartes (marges, en-têtes distincts, survol), sans modification des pages
- [x] G5 : `.app-toolbar`, `.app-card-footer`, `.app-panel`, `border-line`, `text-success`/`text-danger` à la place des 12 couleurs codées en dur
- [x] Typographie des titres
- [x] `docs/DESIGN_SYSTEM.md`

## Phase 4 — Shell applicatif
- [x] Fond d'application teinté, barre latérale bleu nuit (variantes sombres Flux), état actif
- [x] G6 : logo propre (toque) sur tuile sarcelle, aussi sur la page de connexion
- [x] G7 : logo et nom dans l'en-tête mobile
- [x] Page de connexion alignée sur l'identité

## Phase 5 — Tableau de bord
- [x] D1 : carte « À traiter » (matières sans coefficient, étudiants sans note, programmes en brouillon) calculée par `StatistiquesService`, liens vers la liste correspondante ; test
- [x] Fil d'Ariane retiré de l'accueil ; seconde série de graphique en couleur secondaire

## Phase 6 — Étudiants · Phase 7 — Matières
- [x] Design system appliqué ; libellés secondaires lisibles en thème sombre

## Phase 8 — Notes
- [x] N1 : formulaire de saisie — recherche serveur d'étudiant (50 résultats, étudiant choisi toujours proposé) ; test au-delà des premiers résultats
- [x] N1 : liste — recherche texte d'étudiant (`search` ajouté à `NoteService::paginer` / `IndexNoteRequest`, documenté dans `GRADES_AND_RESULTS.md`), filtre d'URL `?etudiant=` conservé et affiché en puce ; test

## Phase 9 — Autres modules
- [!] A1 : gestion des utilisateurs et rôles — décision requise (sécurité, D09)
- [!] A2 : pages Classes / Enseignants — décision requise (D01, lien programmes)
- [!] Validation / création de programmes — D01, D17
- [x] Indicateur « étudiants sans note » relié à un filtre « Sans aucune note » de la liste des étudiants (`sans_note`, page et API) ; tests — fait pendant la revue

## Phase 10 — Cohérence, vérification finale
- [x] Captures « après » clair / sombre / mobile (500 px : largeur minimale de Chrome headless)
- [x] Tests : 494 verts (après la revue)
- [x] Pint sur les fichiers modifiés ; [!] `pint --test` échoue sur 2 fichiers commités non modifiés (préexistant)
- [!] PHPStan : 13 erreurs, toutes préexistantes — prouvé sur l'arbre d'avant-chantier reconstruit (`POST_IMPLEMENTATION_REVIEW.md` §5) ; `composer types:check` exige aussi `--memory-limit` sur ce poste
- [x] Mise à jour de l'audit

## Phase 11 — Revue post-implémentation et stabilisation
- [x] Inventaire git : origine de chaque fichier modifié, vérification des 3 fichiers formatés par Pint (imports uniquement), aucune modification préexistante annulée
- [x] Design system : contraste des couleurs internes de Flux mesuré ; régression AA du fil d'Ariane corrigée (alias `gray` → `zinc`) ; jeton `warning-soft` à la place des `amber-*` bruts
- [x] Tests API des ajouts de contrat (`/api/notes?search`, `a_traiter`, `/api/etudiants?sans_note`)
- [x] PHPStan : attribution des 13 erreurs (0 introduite)
- [x] `docs/POST_IMPLEMENTATION_REVIEW.md`
- [ ] Rétablir un pipeline `composer test` vert (13 erreurs PHPStan, 2 fichiers Pint, option mémoire) — prochaine étape recommandée
- [ ] Passe manuelle dans un navigateur (modales, menus, mobile < 500 px)
