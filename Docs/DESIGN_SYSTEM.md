# Design system — Scolarité

Source unique : `resources/css/app.css` (jetons et règles de composants) et `resources/views/components/ui/*` (composants Blade). Les pages ne définissent **aucune couleur** : elles consomment les jetons via les utilitaires Tailwind (`bg-canvas`, `border-line`, `text-success`…) ou les classes `app-*`.

## Philosophie

Interface de travail pour un usage quotidien et prolongé : calme, lisible, dense sans être chargée.

- **Une identité, une couleur dominante.** Le bleu académique porte l'identité (barre latérale, actions primaires, liens). Tout le reste est neutre.
- **La hiérarchie vient des surfaces, pas des décorations.** Fond d'application teinté, cartes blanches, en-têtes de tableau légèrement grisés : chaque niveau est distinct sans ombre forte ni dégradé.
- **La couleur porte du sens.** Vert / ambre / rouge / bleu clair sont réservés aux statuts. Une couleur n'est jamais la seule information (valeur, libellé ou icône l'accompagnent).
- **Flux d'abord.** Les composants Flux sont utilisés tels quels ; le design system les teinte par les jetons (`--color-accent`, échelle `zinc`) et par quelques règles ciblées sur leurs attributs `data-flux-*`, jamais par des surcharges page par page.

## Palette

### Primaire — bleu pétrole de l'emblème (`brand`)

Dérivé du logo officiel de la Faculté des Sciences et Techniques de Sidi Bouzid (bleus relevés : `#1f7fa8`, `#104060`). Voir « Identité institutionnelle » plus bas.

| Jeton | HEX | Usage |
|---|---|---|
| `brand-50` | `#edf6fa` | fond d'icône de carte statistique |
| `brand-100` | `#d4e9f2` | |
| `brand-200` | `#a9d2e5` | |
| `brand-300` | `#74b4d3` | liens et élément actif en thème sombre / barre latérale |
| `brand-400` | `#3f93bd` | |
| `brand-500` | `#2079a5` | bouton primaire (thème sombre) |
| `brand-600` | `#1a6489` | **accent** : bouton primaire, barres de graphique |
| `brand-700` | `#16516f` | liens (thème clair) |
| `brand-800` | `#14435b` | |
| `brand-900` | `#11364a` | bordure de la barre latérale |
| `brand-950` | `#0b2231` | **fond de la barre latérale**, bandeaux institutionnels (accueil, connexion, courriels) |

Flux lit `--color-accent` (fond des boutons primaires), `--color-accent-content` (liens, élément de navigation actif) et `--color-accent-foreground` (texte sur accent).

### Secondaire — orangé de l'emblème (`secondary`)

`50 #fef6e7` · `100 #fcebc6` · `300 #f5bb55` · `500 #e08a0b` · `600 #b96f07` · `700 #8f5508`.
Usage volontairement rare : filet institutionnel (4 px en tête des bandeaux), surtitres (`700` sur clair, `300` sur `brand-950`), seconde série de graphique (effectif par classe). Jamais `500`/`600` pour du texte sur fond clair. Ne pas l'utiliser pour des actions ni des statuts.

### Neutres (`zinc`, teintés bleu-gris)

L'échelle `zinc` de Tailwind est redéfinie ; Flux l'utilise partout (champs, bordures, textes secondaires), donc toute l'interface est teintée en un point.

`50 #f7f8fa` · `100 #eef1f5` · `200 #e2e6ed` · `300 #cdd3dd` · `400 #9aa3b2` · `500 #646f82` · `600 #4d5768` · `700 #384152` · `800 #252c3a` · `900 #171c27` · `950 #0e121a`

Flux utilise aussi deux teintes `gray` (`gray-500` pour l'élément courant du fil d'Ariane, `gray-800` dans les boutons) : elles sont alignées sur `zinc-500` / `zinc-800`, si bien qu'aucun neutre n'échappe aux jetons.

### Surfaces

| Jeton | Clair | Sombre | Usage |
|---|---|---|---|
| `canvas` | `#f1f3f7` | `zinc-950` | fond de l'application (`<body>`) |
| `surface` | `#ffffff` | `zinc-900` | cartes, en-tête mobile |
| `surface-muted` | `zinc-50` | mélange `zinc-800`/`zinc-900` | en-têtes de tableau, encadrés secondaires, survol de ligne |
| `line` | `zinc-200` | `zinc-800` | toutes les bordures et séparateurs (aussi la couleur de bordure par défaut) |
| barre latérale | `brand-950` | `#0a0e16` | `.app-sidebar` |

### Sémantique

| Jeton | Clair | Sombre | Usage |
|---|---|---|---|
| `success` | `#13795b` | `#4fd1a5` | note ≥ seuil d'admission, rien à signaler |
| `warning` | `#a15c07` | `#f5b454` | points à traiter |
| `danger` | `#b42318` | `#f8877d` | note < seuil, erreurs |
| `info` | `#1f6fa8` | `#7cc0ef` | information |
| `warning-soft` | `#fffbeb` | `warning` à 10 % sur `zinc-900` | fond d'un élément d'alerte (encadré d'anomalie, point à traiter), toujours avec un texte `warning` |

Les **badges** (statut, mention, type de note, statut de programme) utilisent les couleurs nommées de Flux et sont centralisés dans `components/ui/badge-*.blade.php` : DS bleu, Examen violet, TP sarcelle ; Admis vert, Ajourné rouge ; Validé vert, Brouillon ambre, Archivé gris.

## Contraste (WCAG 2.1, mesuré)

| Paire | Ratio |
|---|---|
| blanc sur `brand-600` (bouton) | 6,51 |
| `brand-700` sur blanc (lien) | 8,60 |
| `zinc-500` sur blanc / sur `canvas` / sur `zinc-50` | 5,07 / 4,57 / 4,78 |
| `success` / `warning` / `danger` / `info` sur blanc | 5,37 / 5,19 / 6,57 / 5,39 |
| blanc sur `brand-500` (bouton sombre) | 4,84 |
| `brand-300` sur `zinc-900` · `zinc-400` sur `zinc-900` | 7,48 · 6,70 |
| blanc sur `brand-950` · `brand-100` sur `brand-950` · `brand-300` sur `brand-950` | 16,31 · 13,00 · 7,16 |
| titre de groupe de navigation (`zinc-400`, Flux) sur `brand-950` · sur barre latérale sombre | 6,41 · 7,59 |
| surtitre `secondary-300` sur `brand-950` · `secondary-700` sur blanc | 9,42 · 6,05 |
| en-tête de tableau sombre (`zinc-400` sur `surface-muted`) | 6,03 |
| `warning` sur `warning-soft` (clair · sombre) | 5,00 · 8,26 |
| `success` sur `zinc-100` (point sans alerte) | 4,74 |
| élément courant du fil d'Ariane (`gray-500` → `zinc-500`) sur `canvas` | 4,57 |
| anneau de focus `brand-600` sur blanc (élément non textuel, seuil 3) | 6,51 |

Méthode : formule de luminance relative WCAG 2.1 appliquée aux valeurs HEX ci-dessus (script Node, 2026-12-04). Les couleurs internes de Flux sont mesurées aussi : le `gray-500` d'origine de Tailwind ne donnait que 4,35:1 sur `canvas`, d'où son alignement sur `zinc-500`. Les valeurs issues de `color-mix` (thème sombre) sont mesurées sur leur équivalent sRGB approché.

Exigence : **≥ 4,5:1** pour tout texte. En thème sombre, un texte secondaire utilise `zinc-400` (pas `zinc-500`, 3,4:1). Les éléments graphiques non textuels doivent atteindre 3:1.

## Typographie

- Police : Instrument Sans (`--font-sans`), chiffres tabulaires via `.tabular` pour toute colonne numérique (notes, coefficients, compteurs).
- Titres (`[data-flux-heading]`) : graisse 600, interlettrage −0,011em. Titre de page `flux:heading size="xl" level="1"` ; titre de section `flux:heading` ; description `flux:text` / `flux:subheading`.
- En-têtes de colonnes : 12 px, graisse 600, capitales, interlettrage 0,03em, `zinc-500`.
- Chiffres clés : `text-2xl` / `text-3xl font-semibold`.

## Espacement, rayons, ombres

- Échelle Tailwind (unité 0,25 rem). Conventions : padding de carte `p-5` (1,25 rem) ; barre de filtres `p-4` ; espacement entre blocs `gap-4` (cartes statistiques) / `gap-6`, `mt-6` (sections).
- La première et la dernière colonne d'un tableau dans une carte sont alignées sur le padding de la carte (1,25 rem).
- Rayons : cartes `--radius-card` 0,625 rem ; encadrés 0,5 rem ; contrôles Flux par défaut.
- Ombre unique : `--shadow-card` (très légère). Pas d'autres ombres.

## Composants

| Besoin | Utiliser |
|---|---|
| En-tête de page (fil d'Ariane, titre, description, actions) | `<x-ui.page-header>` ; sans `breadcrumbs` sur l'accueil |
| Carte | `.app-card` |
| Barre de filtres en tête de carte | `.app-toolbar` + grille |
| Pagination en pied de carte | `<flux:pagination :paginator="…" class="app-card-footer" />` (affiche « Affichage de X à Y sur Z résultats ») |
| Encadré secondaire (formulaire dans une modale…) | `.app-panel` |
| Tableau | `flux:table` dans `.app-card` (style appliqué automatiquement) ; colonnes secondaires `hidden md:table-cell` |
| Statistique | `<x-ui.stat-card>` |
| État vide | `<x-ui.empty-state>` (avec action quand elle existe ; distinguer « aucun résultat » de « aucune donnée ») |
| Confirmation destructive | `<x-ui.confirm-modal>` |
| Note sur 20 | `<x-ui.note-valeur>` (couleur selon le seuil de `config/scolarite.php`) |
| Badges métier | `<x-ui.badge-statut|badge-mention|badge-type-note|badge-programme>` |
| Notifications | `Flux::toast(variant: 'success'|'warning'|'danger', …)` |
| Chargement | `wire:loading.class="opacity-60"` sur la zone de résultats ; boutons d'envoi `wire:loading.attr="disabled"` avec libellé « Enregistrement… » |

## Thèmes

Clair et sombre, selon la préférence « Apparence » (Flux, classe `.dark` sur `<html>`). Les jetons de surface et de sémantique sont redéfinis sous `.dark` dans `@layer theme`. La barre latérale porte la classe `dark` dans les deux thèmes : ses composants Flux y prennent leurs variantes sombres sur le fond bleu nuit, sans aucune règle spécifique par élément.

## Ajouter un composant

1. Chercher d'abord un composant Flux ou `x-ui.*` existant.
2. Couleurs : uniquement des jetons (`brand`, `secondary`, `zinc`, `canvas`, `surface`, `surface-muted`, `line`, `success`/`warning`/`danger`/`info`) ou les couleurs nommées des badges Flux. Pas de HEX ni de `gray-*`, `slate-*` dans les vues.
3. Vérifier les deux thèmes ; tout texte secondaire en sombre : `dark:text-zinc-400`.
4. Un composant réutilisé dans plus d'une page va dans `components/ui/`.
5. Accessibilité : libellé (`aria-label`) sur tout bouton icône et tout champ sans étiquette visible ; ne jamais coder une information par la seule couleur.

## Identité institutionnelle

Établissement : **Faculté des Sciences et Techniques de Sidi Bouzid** (Université de Kairouan). Les informations affichées (noms, université, adresse, site) sont centralisées dans `config('scolarite.etablissement')` et proviennent uniquement du logo officiel et de documents publiés sur `fstsbz.rnu.tn` (vérifiés le 2026-12-08). Aucune date de création, statistique, téléphone ni adresse e-mail n'est affichée : non vérifiés.

| Fichier (`public/images/etablissement/`) | Origine | Usage |
|---|---|---|
| `logo-fst-sidi-bouzid-horizontal.png` (620×98) | logo officiel fourni dans le projet (`imgi_17_header_logo.png`) | en-tête de l'accueil, volet de connexion, en-tête des courriels — **fond sombre uniquement** (texte blanc) |
| `logo-fst-sidi-bouzid-vertical.png` (147×176) | logo officiel fourni (`imgi_61_footer_logo.png`) | pied de page de l'accueil — fond sombre uniquement |
| `embleme-fst-sidi-bouzid.png` (110×98) | emblème extrait du logo horizontal (lettrage blanc retiré) | composant `x-app-logo-icon`, barre latérale, favicon — lisible sur fond clair |
| `campus-*.webp` (476×135) | photographies du campus fournies dans le projet, converties en WebP | accueil, volet de connexion |

Aucune image externe n'a été ajoutée. Les photographies sont de petite taille : ne pas les afficher au-delà d'environ 480 px de large (pas de fond plein écran) ; des photographies officielles en haute définition permettraient un visuel d'accueil plus ample.

Pages et gabarits : page publique `welcome.blade.php` (route `home`), gabarit unique des pages d'authentification `layouts/auth/simple.blade.php` (volet institutionnel + formulaire), courriels `resources/views/vendor/mail` (en-tête, pied, thème) et `vendor/notifications/email.blade.php` (formules françaises). Les textes des courriels de réinitialisation et de vérification sont définis dans `AppServiceProvider::configurerCourrielsAuthentification()` ; leurs liens restent ceux du framework.
