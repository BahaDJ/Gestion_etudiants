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
- [x] Evaluation-rule editing in the interface (2026-12-06): "Pondérations" panel on the programme page (`programmes.ponderations`, `programmes.gerer` only, structure modifiable, no grade on the configuration), verified = total 100, journaled on the programme (`programme.ponderations_definies`, D15)

## Milestone 5 — Administration interfaces
- [x] User management: list, search and filters, creation with a password link, editing, multiple roles, activation, reset link, sessions, teacher profile link, coordination scope, history
- [x] Role catalogue page (read-only, permissions by group, holders)
- [ ] JSON API for user management (the pages use the same services)
- [x] Teacher management (2026-12-05): list (search, status and account filters, current assignments, paginated), creation without account, profile page (account link with confirmation, assignment history, subjects), editing, deactivation refused while assignments are current
- [ ] Teacher fields such as department, speciality, staff identifier or phone: not in the schema; needs an institutional decision before any migration
- [x] Teacher self-service page (2026-12-06): `/mes-affectations` (read-only, own assignments only, same rule as `/api/mes-affectations`), sidebar "Mon espace", role-aware dashboard shortcuts for teacher / coordinator / super-admin accounts
- [x] Class management (see Milestone 3)

## Milestone 6 — Academic calculations
- [x] Versioned academic rules (`regles_academiques`): every parameter (D02 mapping, D03 weighting, D04 threshold/compensation/exemption/rounding, D05 mentions) is null until decided; approval by a second account
- [x] Calculation engine ECUE → UE → semester → year (`MoteurResultatsService`), exact rationals, statuses and explanation tree; frozen, reproducible official results with explicit recalculation (`resultats_academiques`)
- [!] D02–D05 **values**: to be decided by the institution (no value activated by default)
- [!] Resit session, UE capitalisation across years, credit accounting: no rule, not implemented
- [!] D07 option groups and choices
- [x] Explanation of a calculation (trace), configuration diagnostic, draft-rule simulation

## Milestone 7 — History and legacy
- [ ] D11 supervised reconciliation of a historical grade with a programme (reason, journal)
- [ ] D13 hour totals with a "complete" indicator
- [!] D10 dropping `matieres.coefficient` / `enseignant_id`: destructive migration, requires explicit authorization after archiving

## Milestone 8 — Quality
- [ ] D16 deferred trigger for the sum of weights + PostgreSQL test
- [x] Green `composer test` pipeline (2026-12-06): the 13 PHPStan errors fixed at their cause, `--memory-limit=1G` in `types:check`
- [ ] Browser pass on the new panels

## Milestone 9 — Self-service and SIS extension (2026-12-06)
- [x] One assignment state rule (`AffectationEnseignant::etat`, `EtatAffectation`): pages and API (`etat`; `en_cours` kept = no end date, for compatibility)
- [x] Student ↔ account link (`etudiants.user_id`, `CompteEtudiantService`, panel on the student page, journaled)
- [x] Student area `/mon-dossier` (`dossier.voir_sien`): identity, active registration, validated programme with current teachers, registration history
- [x] Grade lifecycle (draft → submitted → in review → approved → published → locked, return with reason): `feuilles_notes`, `saisies_notes`, `FeuilleNotesService`, journaled; only publication writes official `notes`
- [x] Teacher gradebook `/feuilles` (bulk entry, absent/exempt ≠ 0, unsaved-changes guard, submission blocked on missing entries or unverified weights) and review workspace (coordinator: review/return; `notes.valider`: approve/publish/lock; no self-approval)
- [x] Student `/mes-notes`: published entries only
- [x] Corrections of published grades (`corrections_notes`, value before/after, reason, requester, decider)
- [ ] Registration number (matricule), editable student contact fields
- [ ] Teacher rosters by class (roster = students currently in the programme; needs the class ↔ assignment link)
- [x] UE / semester / annual averages, compensation, mentions: configurable engine (see Milestone 6); values pending D02–D05
- [ ] Rankings, class averages, transcripts and exports (not requested)
- [ ] Timetable, exam sessions, academic requests, documents, notifications, imports, exports

## Milestone 10 — Progression, resit, capitalisation, options (2026-12-07)

- Done:
  - Rules-version workflow (submit, return with a motive, approval by a third account, archive, application period).
  - Resit sessions: eligibility, registration, resit sheets, separate frozen resit results.
  - UE capitalisation: propose, approve, reject, revoke; applied in the engine.
  - Optional UE groups and choices.
  - Credits and progression, with administrative confirmation.
  - Pages, dashboard counters and tests.
- Pending institutional decisions: values of every D-RESIT, D-CAP, D-OPT, D-CRED and D-PROG parameter. These require a reading of the arrêté of 7 July 2023 (still unread) and the institution's approval.
- Not done:
  - Attempt limits.
  - Capitalisation validity periods.
  - Option prerequisites.
  - Enrolment generated from a progression decision.
  - Notifications.
- Browser verification of the new screens is pending.

## Milestone 11 — Stabilisation and production readiness (2026-12-08)

### Verified by automated tests (PostgreSQL, 809 tests)
End-to-end workflows spanning several roles:
- Main session: freeze → resit session → student and staff registration → teacher resit sheet → two-account approval and publication → closure → separate resit freeze. The main-session result is kept.
- Capitalisation: proposal → approval by another account → applied in the engine → revocation.
- Options: group → student choice → staff validation → engine.
- Credits and progression: evaluation → confirmation, with a motive on override.
- Tests: `tests/Feature/Academique/IntegrationProgressionTest.php`, `ProgressionAcademiqueTest.php`, `tests/Feature/Ui/ProgressionPagesTest.php`, `RenduPagesProgressionTest.php`.

### Defects fixed

1. **Two resit sheets for the same element and session.** The engine silently kept the last one.
   - Fix: refused in `FeuilleNotesService::creer`, under a session lock.
   - Safety net: a partial unique index (new corrective migration).
2. **Resit grade of a non-registered student.** The engine counted it.
   - Fix: the engine now requires an active registration.
3. **Resit grades in the legacy indicative averages.** They were averaged with the main exam.
   - Fix: excluded in `ResultatEtudiantService`.
4. **Validating an option choice did not flag frozen results** as `a_recalculer`.
   - Fix: it now flags them.
5. **Staff could cancel resit registrations in a closed session.**
   - Fix: refused in the service.
6. **Progression was evaluated on results flagged `a_recalculer`.**
   - Fix: the evaluation is now `indetermine` with the reason. Confirming any decision then requires a motive.
7. **Registrations of students who left the programme were invisible** and so could not be cancelled.
   - Fix: they are listed on the resit page for explicit cancellation. They are never cancelled automatically.
8. **Configuration modals were rendered for users without the right.** The server already refused the action.
   - Fix: the modals are rendered only when authorised.
9. **The results page kept the opened detail when the session changed.**
   - Fix: the detail is reset.
10. **No confirmation on two significant actions:** capitalisation approval and a student withdrawing a choice.
    - Fix: confirmation prompts added.

### Performance
The progression, resit and results pages evaluated the whole cohort on every render (~8 queries per student on the progression page). They are now paginated (25 students per page) and have a search field. The resit page also has an eligibility filter for the displayed page.

Measured on the test database:

| Page | Before | After |
|---|---|---|
| Progression | 333 queries / 41 students; grew linearly | ≈ 206 queries at 41 **and** at 121 students |
| Resit | 132 queries / 41 students; grew linearly | ≈ 87 queries at 41 **and** at 121 students |

- The results preview runs the engine for the displayed page only. Frozen results, which carry a large explanation tree, are loaded for that page only.
- No caching was added: results and decisions are always read fresh.

### Migration readiness (inspected, nothing executed)

Development database `gestion_etudiants`, state from `migrate:status` (read-only) on 2026-12-08:

| Migration | State | Assessment |
|---|---|---|
| `2026_12_06_100000` → `100200` | Ran (batches 2–3) | — |
| `2026_12_06_100300_add_contexte_soumission_to_saisies_notes_table` | **Ran (batch 4)** | Additive. Down drops the two snapshot columns. |
| `2026_12_06_100400_create_regles_et_resultats_academiques_tables` | **Ran (batch 4)** | It was edited in place before being applied. The live schema matches the current file (statut `soumise`, period columns, `session` column, `(etudiant, programme, periode, session)` index, all verified by read-only queries). **Any other environment that applied an earlier version must be checked** (query below). |
| `2026_12_07_100000_create_progression_academique_tables` | **Ran (batch 4)** | Schema matches the file. |
| `2026_12_08_100000_add_controle_unique_index_to_feuilles_notes_table` | **Pending (new)** | Additive partial unique index, no data change. It fails, changing nothing, if duplicate resit sheets exist. The development database has none (0 resit sheets). |

Check for an environment that applied an earlier version of `100400`. It must return 2 rows (if not, write a corrective migration; never re-edit `100400`):
```sql
SELECT column_name FROM information_schema.columns
WHERE (table_name='regles_academiques' AND column_name='soumise_par') OR (table_name='resultats_academiques' AND column_name='session');
```

Destructive rollbacks — **do not roll back; restore a backup instead**:
- Rolling back batch 4 drops `regles_academiques`, `resultats_academiques` and every progression table.
- Rolling back `2026_12_07_100000` drops `feuilles_notes.session_controle_id`. Remaining resit sheets would then be read as **main-session** sheets, a silent reinterpretation of grades.

**Backups.** In the repository root:
- `backup.dump` (7 Dec 2026) and `backup_before_grade_sheets.dump` are **empty (0 bytes)**: those backups failed. The redirect created the file even though `pg_dump` failed, probably on authentication.
- The only non-empty dump is `backup_before_d12.dump` (5 Dec 2026).
- Root `*.dump` files are now git-ignored: they contain personal data.

### Safe deployment procedure (development / staging)
1. Back up, writing the file with `-f` (no shell redirect), and verify it:
   ```
   pg_dump -h 127.0.0.1 -U <user> -Fc -f backup_YYYYMMDD.dump gestion_etudiants
   pg_restore --list backup_YYYYMMDD.dump | head
   ```
   The file must not be empty and the list must show `TABLE` entries.
2. Check for duplicate resit sheets. Expect 0:
   ```
   SELECT session_controle_id, programme_matiere_id, count(*) FROM feuilles_notes WHERE session_controle_id IS NOT NULL GROUP BY 1, 2 HAVING count(*) > 1;
   ```
3. Run `php artisan migrate --pretend`, then `php artisan migrate`, then `php artisan migrate:status`.
4. Run `composer install --no-dev -o`, `npm ci && npm run build`, then `php artisan optimize`.
5. Recovery: `pg_restore --clean --if-exists -d gestion_etudiants backup_YYYYMMDD.dump`. Never `migrate:rollback` across batch 4.

### Required configuration
- PostgreSQL ≥ 16. Development: `gestion_etudiants`. Tests: `gestion_etudiants_test`, in `phpunit.xml` / `.env.testing`. SQLite is not supported.
- `config/scolarite.php`: legacy thresholds only, unrelated to the academic engine.
- Academic rules are data: an approved `RegleAcademique` version per academic year, entered and approved by two distinct `admin_academique` accounts.

### Not verified / remaining
- **Browser verification:** not performed. No browser automation was available in this environment. Done instead:
  - HTTP renders of every new or modified page, per role (layout, navigation, Flux components, action visibility, empty states).
  - Compilation of every Blade view (`view:cache`).
  - Route list.

  Still unverified: JavaScript and Livewire hydration errors in a real browser, mobile and dark-mode rendering, visual layout.
- **Concurrency:** covered by row locks and unique indexes, and by tests of the indexes and the lock-protected re-checks. No true parallel-request test exists.
- **Institutional decisions:** every D-RESIT, D-CAP, D-OPT, D-CRED and D-PROG value. The arrêté of 7 July 2023 is still unread.

## Milestone 12 — Teacher and student portals MVP (2026-12-08)

- Teacher: scoped dashboard, assignment actions and history, `mes-etudiants` (search, filter, pagination, IDOR-safe), sheet tracking filters (à corriger, matière, contrôle), resit sheet section.
- Student: dashboard panel, dossier number, `Mes notes` filters, session column and UE/ECUE breakdown, `Mon parcours` history and explanations.
- Dev-only demo seeder, supervisor guide `DEMO_GUIDE.md`. Not browser-verified (manual checklist in the guide). Transcripts and exports remain future work.

## Milestone 13 — Account lifecycle and onboarding (2026-12-09)

- **Done:**
  - Automatic account provisioning for student and teacher records.
  - Activation by invitation, separate from password reset.
  - Resend and revoke actions; activation and last-login tracking.
  - Regularisation report and safe provisioning: `comptes:reconcilier`, Utilisateurs → Régularisation.
  - Self-deletion blocked for linked accounts.
  - Case-insensitive unique account e-mail.
- **Pending migration:** `2026_12_09_100000_create_invitations_compte_table`.
  - Required before deploying this code; back up first.
  - Fails explicitly if duplicate account e-mails exist.
- **After migrating:**
  - Check mail delivery (`APP_URL`, `MAIL_*`).
  - Run `php artisan comptes:reconcilier`, then `--provisionner`.
  - Resolve the conflicts listed in Régularisation (1 student e-mail conflict found in the development data).
- **Institutional confirmation needed:**
  - The invitation lifetime (default 7 days).
  - Whether scolarité staff may trigger student account creation.
  - Whether deactivating a teacher record should also disable the account.
