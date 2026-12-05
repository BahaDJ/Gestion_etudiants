# Gestion d'étudiants et de notes

Application d'administration de la scolarité : étudiants, matières, notes (DS, examen, TP), programmes,
affectations d'enseignants, moyennes pondérées, mentions et statut d'admission.

**Pile technique** : Laravel 13 · PHP 8.4 · PostgreSQL · Livewire 4 · Flux · Blade · Alpine.js · Tailwind CSS 4 · Vite.
Authentification par session (Laravel Fortify). Aucune dépendance front supplémentaire (pas de bibliothèque de graphiques).

## Installation

```bash
composer install
cp .env.example .env          # puis renseigner DB_* (PostgreSQL) et, si souhaité, APP_LOCALE=fr
php artisan key:generate
php artisan migrate --seed    # le seeder fournit des données de démonstration
npm install
npm run build                 # ou : composer run dev (serveur + Vite)
php artisan serve
```

Le sélecteur de recherche utilise `ILIKE` : **PostgreSQL est obligatoire** (y compris pour les tests).

L'accès à la gestion académique est réservé au rôle `admin` ; un compte administrateur est créé par le seeder
(voir `database/seeders`). Les autres rôles ne voient que le tableau de bord (message d'accès restreint).

## Tests

```bash
php artisan test                                       # suite complète
php artisan test tests/Feature/Note tests/Feature/Reference   # API notes, résultats, listes, statistiques
php artisan test tests/Feature/Ui                      # pages Livewire (navigation, CRUD, validation)
vendor/bin/pint --test                                 # style du code
```

> Les tests ajoutés pour les notes, les résultats, les listes de référence, les statistiques et l'interface
> Livewire (`tests/Feature/Note`, `Reference`, `Ui`) ont été écrits sans pouvoir être exécutés : ils doivent être
> lancés dans un environnement PHP 8.4 + PostgreSQL avant toute conclusion.

## Architecture

| Couche | Rôle |
|---|---|
| `app/Services/*` | **Toute la logique métier** (CRUD, règles de notes, calcul des résultats). Utilisés par l'API et par l'interface. |
| `app/Http/Controllers/Api` + `routes/api.php` | API JSON (session + CSRF, rôle admin). Documentation : [`docs/GRADES_AND_RESULTS.md`](docs/GRADES_AND_RESULTS.md). |
| `app/Http/Requests` | Règles de validation, **partagées** avec l'interface via `App\Support\ReglesFormulaire`. |
| `app/Policies` | Autorisation (admin uniquement), appliquée par l'API et par chaque action Livewire (`Gate::authorize`). |
| `resources/views/pages/*` | Pages Livewire (composants à fichier unique) : `dashboard`, `etudiants`, `matieres`, `notes`, `programmes`. |
| `resources/views/components/ui/*` | Composants Blade réutilisables : en-tête de page, cartes, états vides, badges, modale de confirmation. |
| `resources/css/app.css` | Design tokens (palette de marque `--color-brand-*`, rayons, ombres) et classes `.app-card`, `.tabular`. |

Principes : les pages Livewire appellent les services directement (pas d'appel HTTP vers la même application) ;
Alpine n'est utilisé que via Livewire/Flux (modales, menus) ; le calcul des moyennes n'existe **qu'une fois**
(`ResultatEtudiantService` → `MoyenneService`) et n'est jamais reproduit côté navigateur.

### Pages

| URL | Contenu |
|---|---|
| `/dashboard` | Compteurs (étudiants, matières, classes, programmes, notes), répartition par type et par classe, dernières notes. |
| `/etudiants` | Liste (recherche, filtre classe, tri, pagination), création / modification en modale, suppression confirmée. |
| `/etudiants/{id}` | Profil académique : informations, moyenne générale pondérée, mention, statut, moyennes par matière, détail des notes (ajout / modification / suppression). |
| `/matieres`, `/matieres/{id}` | Liste, CRUD, détail (coefficient, enseignant, notes, programmes où la matière est enseignée). |
| `/notes` | Liste filtrable (étudiant, matière, type), saisie / modification / suppression. |
| `/programmes`, `/programmes/{id}` | Catalogue, structure par semestre (UE, ECUE, règles d'évaluation, anomalies), enseignant en vigueur, historique, affectation et remplacement. |

## Règles métier et limites connues

- Note : entre 0 et 20, deux décimales au plus ; type DS, EXAMEN ou TP ; l'étudiant et la matière d'une note ne se modifient pas.
- Moyenne d'une matière : moyenne arithmétique de ses notes. Moyenne générale : moyenne pondérée par `matieres.coefficient`.
  Mention et statut : seuils de `config/scolarite.php` ; la mention est **indicative** (`mention_officielle: false`).
- Une matière sans coefficient (matières des fiches officielles) n'est pas comptée dans la moyenne générale et est signalée à l'écran.
- **Non implémentés volontairement** (règles académiques non confirmées, voir `docs/ACADEMIC_SUBJECTS_PENDING_DECISIONS.md`,
  D03 à D05) : moyennes d'UE / semestre / année, validation académique, mentions officielles, moyenne de classe,
  classement, exports CSV/PDF et bulletins.
- Les listes déroulantes d'étudiants (filtre et saisie de note) affichent les 500 premiers étudiants par ordre alphabétique.
- Les pages de connexion et de paramètres du kit de démarrage Laravel restent en anglais.
- Code HTTP d'une note invalide : 422 (convention Laravel du projet) ; le sujet mentionne 400.
