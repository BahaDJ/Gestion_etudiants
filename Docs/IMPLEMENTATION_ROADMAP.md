# Implementation roadmap

Legend: `[x]` done and tested · `[ ]` to do · `[!]` blocked by an institutional decision or by a destructive operation that requires explicit authorization.

## Milestone 1 — Decisions and architecture
- [x] Discovery: code, migrations and PostgreSQL 18.6 checked (`btree_gist` present)
- [x] `ACADEMIC_DECISIONS_RESOLVED.md` (D01–D17), `ACADEMIC_DOMAIN_MODEL.md`, `ACADEMIC_WORKFLOWS.md`

## Milestone 2 — Foundations and security
- [x] Audit log `journal_audit` + `JournalAuditService` (transactional)
- [x] D09: `enseignants.user_id` (unique, not fillable, SET NULL), `CompteEnseignantService`, admin API, `/api/mes-affectations` isolated per teacher
- [x] Multiple roles per account (RBAC): `user_roles`, `Role`/`Permission` catalogue in code, coordinator scope `programme_coordinateurs`, `permission` middleware, all Policies migrated, anti-escalation rules, last super administrator protected, deactivation, session revocation, audit (2026-12-05, see `SECURITY_AND_PERMISSIONS.md`)
- [!] Dropping the frozen `users.role` column: destructive, requires explicit authorization

## Milestone 3 — Academic structure
- [x] D08: `inscriptions` table, one active registration per student enforced by the DB, transfer on class change, `notes.inscription_id`, initialisation command
- [x] Registration history in the student profile (registration, closing)
- [x] Class management (2026-12-05): list with search, status and programme filters and counts; creation; detail with academic context and students; editing; archive / reactivate (no deletion); enrolment of a student through `InscriptionService` (see `ACADEMIC_WORKFLOWS.md`)
- [ ] Coordinator read access to the classes of coordinated programmes: needs a decision (it would expose student names to a role that has no `etudiants.voir`)

## Milestone 4 — Programme workflows
- [x] D17: lifecycle, transitions, frozen structure, archiving guarded, review option
- [x] D01: duplication to a year (deep copy, provenance)
- [x] "Cycle de vie" panel on the programme page (transitions, direct validation, duplication, journal)
- [x] D12 (2026-12-05): anomaly dashboard (import codes + objective checks, computed, never stored), correction proposal → review → approval / rejection → application, explicit conflicts, original imported value kept (`valeurs_importees`), `statut_donnees` → `verifie` once resolved, audit history (see `ACADEMIC_WORKFLOWS.md`)
- [ ] D12 authority: who approves officially, whether coordinators may propose, mandatory separation of duties (provisional settings in place)
- [x] Draft editing in the interface (2026-12-05): `/programmes/{id}/edition`, draft creation, identity / UE / ECUE editing for `brouillon` and `a_corriger`, journaled, search and year filter on the list (see `ACADEMIC_WORKFLOWS.md`)
- [ ] Coordinator editing of assigned drafts: needs a decision (today read-only)
- [ ] Evaluation-rule editing in the interface (weights; `RegleEvaluationService` exists)

## Milestone 5 — Administration interfaces
- [x] User management: list, search and filters, creation with a password link, editing, multiple roles, activation, reset link, sessions, teacher profile link, coordination scope, history
- [x] Role catalogue page (read-only, permissions by group, holders)
- [ ] JSON API for user management (the pages use the same services)
- [x] Teacher management (2026-12-05): list (search, status and account filters, current assignments, paginated), creation without account, profile page (account link with confirmation, assignment history, subjects), editing, deactivation refused while assignments are current
- [ ] Teacher fields such as department, speciality, staff identifier or phone: not in the schema; needs an institutional decision before any migration
- [ ] Teacher self-service page (today the teacher area is the JSON endpoint `/api/mes-affectations` only)
- [ ] Class management

## Milestone 6 — Academic calculations
- [!] D02 mapping of grade types to components — mechanism to build, **no mapping activated** without approval
- [!] D03/D04/D05 versioned regulation (strategies, thresholds, rounding, simulation vs official) — mechanism to build, **no formula activated**
- [!] D07 option groups and choices
- [ ] Explanation of a calculation (trace)

## Milestone 7 — History and legacy
- [ ] D11 supervised reconciliation of a historical grade with a programme (reason, journal)
- [ ] D13 hour totals with a "complete" indicator
- [!] D10 dropping `matieres.coefficient` / `enseignant_id`: destructive migration, requires explicit authorization after archiving

## Milestone 8 — Quality
- [ ] D16 deferred trigger for the sum of weights + PostgreSQL test
- [ ] Green `composer test` pipeline (13 pre-existing PHPStan errors, 2 Pint files, memory option)
- [ ] Browser pass on the new panels
