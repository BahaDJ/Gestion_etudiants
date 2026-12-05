# Testing and validation

## Commands

```bash
php artisan test --compact                               # full suite (real PostgreSQL)
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse --memory-limit=1G            # composer types:check runs out of memory without it on some machines
```

## State on 2026-12-05 (after D12 source-data corrections)

| Check | Result |
|---|---|
| Baseline before the work | 615 / 615 (3,079 assertions), PHPStan 13, re-run and confirmed (with the uncommitted D12 draft files present). |
| Pest | **669 / 669** (3,311 assertions); 54 new tests in `tests/Feature/Academique/CorrectionDonneesTest.php` (proposal validation, forged targets, lifecycle and transition map, rejection reason, double validation, stale copies, conflicts before approval and before application, deleted target, programme no longer in draft, rollback on validation failure, active programmes and grades untouched, PostgreSQL constraints, imported-value snapshot, duplication), `tests/Feature/Academique/DetectionAnomaliesTest.php` (clean records, each objective check, merged origins, decisions and information, determinism without writes, every import code, coordinator scope) and `tests/Feature/Ui/CorrectionsPageTest.php` (full workflow from the pages, conflict display, six roles, coordinator scope and forged keys, locked action, double validation, menu). |
| PHPStan level 7 | 13 errors, the same pre-existing set; none in D12 files. |
| Pint | `pint --test` passes on the **whole repository** (the formatting issue in `ImportProgrammeOfficielService` is gone because the file was reformatted while editing it). |
| Migrations | `2026_12_05_110000_create_corrections_donnees_table`, `2026_12_05_110100_add_valeurs_importees_to_academic_tables`: additive; `migrate:rollback --step=2` then `migrate` run on the test database, both succeeded. Not run on the development database. |
| Concurrency | Covered by stale-instance tests (the service re-reads under `FOR UPDATE`, so a second decision or application fails) and by the partial unique index (`sqlState` 23505). Truly parallel requests (two connections) are not tested. |
| Browser | Not checked in a real browser. The pages are tested through Livewire's rendered HTML only. |

## State on 2026-12-05 (after the draft programme editor)

| Check | Result |
|---|---|
| Baseline before the work | 586 / 586 (2,922 assertions), PHPStan 13, re-run and confirmed. |
| Pest | **615 / 615** (3,079 assertions); 29 new tests in `tests/Feature/Academique/EditionProgrammeTest.php` and `tests/Feature/Ui/EditionProgrammePageTest.php`. |
| PHPStan level 7 | 13 errors, the same pre-existing set (`CreateAdminUser`, `AffectationEnseignantController` ×2, `NoteResource`, `AffectationEnseignantService` ×3, `EtudiantService` ×2, `MatiereService` ×2, `NoteService`, `ReglesFormulaire`). |
| Pint | Clean on every changed file. `pint --test` on the whole repository still fails on `app/Services/Import/ImportProgrammeOfficielService.php` (pre-existing), so `composer test` fails at its first step. |
| JavaScript tests | None in the project. |
| Migrations | None added. |
| Browser | Not checked: no browser automation in this environment. |

## State on 2026-12-05 (after teacher management)

| Check | Result |
|---|---|
| Pest | **586 / 586** (2,922 assertions); 18 new tests in `tests/Feature/Academique/EnseignantApiTest.php` and `tests/Feature/Ui/EnseignantsPageTest.php` (creation without account, validation and duplicates, protected fields, editing isolated from account and assignments, deactivation rule, audit, e-mail not exposed in the public list, no delete route, pagination, search and filters, link with role check and confirmation, duplicate link refused, unlink keeps profile and assignments, six roles). |
| PHPStan level 7 | 13 errors, the same pre-existing set. |
| Migrations | None added. |
| Browser | Not checked in a real browser (no browser automation in this environment). |

## State on 2026-12-05 (after class management)

| Check | Result |
|---|---|
| Pest | **568 / 568** (2,778 assertions); 16 new tests in `tests/Feature/Academique/ClasseApiTest.php` and `tests/Feature/Ui/ClassesPageTest.php` (CRUD, validation, no side-effect creation, history protection, archive rules, enrolment through `InscriptionService`, authorization for six roles, no delete route). |
| PHPStan level 7 | 13 errors, the same pre-existing set. |
| Migrations | None added: the existing `classes` table (`actif`, `programme_id`, case-insensitive unique code) already covers the feature. |
| Browser | Not checked in a real browser; pages are covered by Livewire tests only. |

## State on 2026-12-05 (after RBAC)

| Check | Result |
|---|---|
| Pest | **552 / 552** (2,663 assertions). One existing assertion was replaced: `isAdmin()` no longer exists, and `EtudiantAuthorizationTest` now asserts "no role and no administration permission" instead, which is stricter. |
| PHPStan level 7 | **13 errors, the same pre-existing set**: none in the new code. |
| Migrations | The RBAC migration is exercised down → legacy rows → up inside `RbacTest`. |
| `composer test` | Still **fails** because of the pre-existing PHPStan and Pint issues. |

New files: `tests/Feature/Securite/RbacTest.php` (migration, DB constraints, union of permissions, teacher + coordinator isolation, registrar limits, 403 before binding, anti-escalation, last super administrator, deactivation and login, session revocation, audit, migrated admins) and `tests/Feature/Ui/UtilisateursPageTest.php` (list and filters, creation with reset link, academic admin limits, self-modification refused, deactivation, coordination scope and teacher link, pages refused to four roles, role catalogue, coordinator's cycle-vie panel).

## State on 2026-12-04

| Check | Result |
|---|---|
| Pest | **523 / 523** (2,527 assertions). There were 494 before this milestone; nothing was removed or weakened. |
| Pint (changed files) | Passes. `pint --test` on the whole repo still fails on 2 committed files that pre-date this work. |
| PHPStan level 7 | **13 errors, the same as before**: none is in the new code. Their attribution is in `POST_IMPLEMENTATION_REVIEW.md` §5. |
| Migrations | Up, down, then up again on the test database. |
| `composer test` (full pipeline) | **Fails**, because of the pre-existing PHPStan and Pint issues. |

## New test files

| File | Covers |
|---|---|
| `tests/Feature/Academique/InscriptionTest.php` | Registration, refusals (double active registration, year inconsistency), DB constraints, class transfer keeping the history, closing and cancelling, the initialisation command with a dry run, the API and its admin-only access. |
| `tests/Feature/Academique/CycleVieProgrammeTest.php` | Valid and invalid transitions, the audit log, the archive guard, the mandatory review option, the frozen structure, duplication (deep copy, source untouched, duplicate refused), the API and its permissions. |
| `tests/Feature/Academique/CompteEnseignantTest.php` | Linking (role, uniqueness, no mass assignment, `SET NULL` on account deletion), teacher isolation on `/api/mes-affectations`, the admin API. |
| `tests/Feature/Ui/WorkflowsAcademiquesPageTest.php` | The Livewire components: registration and service errors, IDOR on closing, the transition journal, a forbidden transition, duplication with redirect, access refused to a non-admin. |

## Not verified

- **Visual rendering of the two new panels.** The components are tested through their HTML output, but no screenshot was taken and no real browser was used. The modals and the radio group in particular are unchecked.
- Concurrency: the database guarantees are tested, but not parallel requests.
