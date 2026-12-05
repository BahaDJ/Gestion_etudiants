# Academic domain model

State as implemented on 2026-12-04. Decisions referenced as Dxx are in `ACADEMIC_DECISIONS_RESOLVED.md`. `database-architecture.md` only describes the five original tables and is kept for history.

## Entities

| Entity (table) | Role | Key rules |
|---|---|---|
| `AnneeUniversitaire` (`annees_universitaires`) | Academic year | `AAAA-AAAA` label, `date_fin > date_debut` (CHECK). |
| `Specialite` (`specialites`) | Specialty | Created manually by an administrator (D06); never created by the import. |
| `Programme` (`programmes`) | Curriculum of one level, for one specialty and one year | Lifecycle `brouillon → en_revue ⇄ a_corriger → approuve → valide → archive` (D17). Specialty and year are mandatory from `approuve` on (CHECK). Unique (specialty, year, level). `programme_source_id` = provenance of a duplicated programme (D01). |
| `UniteEnseignement` (`unites_enseignement`) | UE | Semester must match the level; code unique per programme. Edited in the draft editor while the programme is `brouillon` or `a_corriger`; deleted only when empty. |
| `ProgrammeMatiere` (`programme_matieres`) | ECUE: one subject inside one UE | Hours stay NULL when unknown (D13); source codes and annex titles are kept (D14). |
| `RegleEvaluation` (`regles_evaluation`) | Component weight of an ECUE | Total 100 required for a `verifie` configuration; only `verifie` is calculable (D15). |
| `Classe` (`classes`) | Cohort | Attached only to a `valide` programme. |
| `Etudiant` (`etudiants`) | Student record | `classe_id` = **current** class (compatibility). |
| `Inscription` (`inscriptions`) | Dated registration of a student in a class for a year (D08) | At most one `active` per student (partial unique index). `programme_id` copied from the class at registration time. `active` ⇔ no end date (CHECK). |
| `Note` (`notes`) | Grade | `programme_matiere_id` (programme path) or `matiere_id` only (historical path, D11). `inscription_id` = active registration when the grade was entered, NULL for older grades. |
| `Enseignant` (`enseignants`) | Teacher academic profile: `nom`, `prenom`, `email` (unique case-insensitively), `actif` | Exists without an account. `user_id` nullable, unique, `ON DELETE SET NULL`; never mass-assignable (D09). The profile e-mail is a contact address, separate from the login e-mail of a linked account: each record is the source of truth for its own e-mail and editing one never changes the other. Never deleted (assignments reference it): deactivated. |
| `AffectationEnseignant` | Teacher ↔ ECUE over a period | No overlap per ECUE (exclusion constraint, `btree_gist`). |
| `JournalAudit` (`journal_audit`) | Append-only audit log | Written inside the transaction of the audited action. |

## Context of a grade

1. A grade on the programme path requires the student's **current class** to be attached to a `valide` programme that contains the ECUE (`NoteService::verifierContexte`, unchanged).
2. The grade records the student's active registration (`inscription_id`), so its year and class remain known after any later class change.
3. Changing the class of a registered student goes through `InscriptionService::changerClasse`: the active registration is closed (`transferee`) and a new one is opened in the same year. `etudiants.classe_id` is updated in the same transaction.

## Legacy compatibility (D10, D11)

- `matieres.coefficient` and `matieres.enseignant_id` are **deprecated but kept**. `/api/matieres` keeps its contract, covered by the existing Matiere API tests. Removing these columns requires first archiving `(matiere_id, enseignant_id, coefficient)` and then explicit authorization, because the migration is destructive.
- Grades without `programme_matiere_id` keep the legacy indicative average (`MoyenneService`). They are never attached to a programme automatically.
- Students who existed before registrations have none until an administrator runs `academic:inscriptions:initialiser --annee=AAAA-AAAA`. No year is inferred.

## Not modelled yet (academic rules pending)

These still wait on institutional rules: the grade-type → component mapping (D02), versioned regulations and UE/semester/year aggregation (D03, D04), distinctions linked to a regulation (D05), optional-unit choices (D07), and the source-data correction requests (D12). See `IMPLEMENTATION_ROADMAP.md`.
