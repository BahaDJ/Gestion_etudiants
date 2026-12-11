# Security and permissions

## Model (since 2026-12-05)

| Concept | Where | Notes |
|---|---|---|
| Identity | `users` | One account per person. `actif` (deactivation without deletion). |
| Academic profiles | `enseignants.user_id` (D09) | A teacher record is linked to at most one account, by an explicit admin action. Same rule for students: `etudiants.user_id` (unique, `ON DELETE SET NULL`, not mass-assignable), linked by `CompteEtudiantService` (role `etudiant` required, no replacement without unlinking, journaled `etudiant.compte_lie` / `etudiant.compte_delie`); linking needs `etudiants.gerer` **and** `utilisateurs.voir`. |
| Roles | `user_roles (user_id, role)` | **Several roles per account.** Values are a closed list (`App\Enums\Role` + CHECK `user_roles_role_valide`). |
| Permissions | `App\Enums\Permission` | Atomic actions (`etudiants.gerer`, `programmes.coordonner`…). Mapping role → permissions is `Role::permissions()`. |
| Resource scope | `programme_coordinateurs (programme_id, user_id)`, `enseignants.user_id` | A permission never opens every resource: Policies also check the scope. |

**Why role and permission definitions live in code, not in tables.** The brief forbids an editor that would let an administrator grant themselves arbitrary privileges. A versioned enum is reviewed with the code, cannot be changed at runtime, and needs no extra tables or package. Assignments, which do change at runtime, are in the database with FKs, a CHECK and the audit log. Adding a role means editing `Role`, then a migration of the CHECK.

**No package.** Spatie Laravel Permission is not installed. It would have added runtime-editable roles and permissions (the risk above), a cache layer and a second naming scheme, for no capability the app needs.

## Roles (technical proposals, not the university's official structure)

| Role | Permissions | Scope |
|---|---|---|
| `super_admin` | Accounts (view, manage), assign all roles | System only: **no academic right on its own**. |
| `admin_academique` | Students, registrations, grades, **grade sheets (`notes.valider`: approve, publish, lock, decide grade corrections)**, structure, all programmes (draft creation and editing, full lifecycle), statistics, view accounts, assign academic roles | All academic resources. |
| `scolarite` | Students, registrations, view grades, view structure, statistics | All students. Cannot enter grades or touch programmes. |
| `coordinateur` | `programmes.coordonner` | **Only the programmes assigned in `programme_coordinateurs`**: view, journal, submit for review; view anomalies, propose source-data corrections and submit or cancel their own (D12, provisional). Never approves, validates, archives, duplicates, or decides on / applies a correction. |
| `enseignant` | `affectations.voir_siennes`, `notes.saisir_siennes` | Only the assignments of the linked teacher record (`/api/mes-affectations`); grade sheets (`/feuilles`) only for subjects with a **current** assignment (create, enter, submit, request a correction while published); past assignments are read-only. |
| `etudiant` | `dossier.voir_sien` | Only the linked student record (`/mon-dossier`): identity, registrations, the **validated** programme of the active registration; `/mes-notes`: only their own entries from **published or locked** sheets (no draft, no review comment, no average). |

Effective permissions = union over the account's roles; **a deactivated account has none**.

## Migration of the old single role

Migration `2026_12_05_100000_create_user_roles_tables` (additive, tested up / down / up):

| Old `users.role` | New `user_roles` |
|---|---|
| `admin` | `super_admin` + `admin_academique` (exactly the old rights: academic administration, plus account management, which only an admin could ever do) |
| `enseignant` | `enseignant` |
| `etudiant` | `etudiant` |

`users.role` is **kept, frozen and no longer read**. Dropping it is a destructive migration that needs explicit authorization. `user:create-admin` still writes it for consistency and also assigns the two roles. Rolling the migration back loses only role assignments made after it.

Code consumers migrated: `EnsureUserHasRole` (removed, replaced by `EnsureUserHasPermission`), `User::isAdmin()/hasRole()` (removed), every Policy, the `voir-statistiques` Gate, the sidebar, the dashboard, `CompteEnseignantService`, `UserFactory` (`admin()` = the two migrated roles; `avecRoles(...)`).

## Enforcement layers

1. **Route groups** — `permission` middleware (`EnsureUserHasPermission`): the admin group needs at least one administration permission; the teacher page needs `affectations.voir_siennes`, the student page `dossier.voir_sien` (both excluded from the administration permissions). It runs before route-model binding, so an account with no right gets 403, never 404.
2. **Policies** — checked in Form Requests, controllers and **every Livewire action**. They check the permission **and** the scope (`User::coordonne($programme)`, `Programme::visiblesPar($user)` for lists).
3. **Every permission is also a Gate ability** (`@can('utilisateurs.gerer')`). Buttons a role cannot use are hidden, but hiding is never the control.
4. **`EnsureCompteActif`** (web group, before the permission check) reloads the account's roles on every request. A revoked role takes effect immediately, and a deactivated account is logged out.

## Anti-escalation rules (`UserPolicy`)

- Nobody changes **their own** roles or status, super administrators included.
- System roles (`super_admin`, `admin_academique`) are assigned and removed only with `roles.attribuer_systeme` (super administrators).
- An account holding a system role can be modified only by a holder of `roles.attribuer_systeme`. An academic administrator cannot touch a super administrator.
- Creating, editing, deactivating accounts and sending reset links require `utilisateurs.gerer` (super administrators).
- **Last active super administrator**: the role cannot be removed, the account cannot be deactivated, and the owner cannot delete it from the settings page. `RoleService::verifierPasDernierSuperAdmin` locks every active super administrator row (`FOR UPDATE`), so two concurrent removals cannot both succeed.
- Coordination scope can only be given to an account that holds the coordinator role; removing the role removes the scope.

## Sessions and passwords

| Event | Effect |
|---|---|
| Role withdrawn | Account's database sessions deleted, `remember_token` rotated. |
| Account deactivated | Same, plus login refused (`Fortify::authenticateUsing`, message only after a correct password) and `EnsureCompteActif` logs out any request still carrying a session. |
| E-mail changed | `email_verified_at` reset, sessions closed. |
| Account created | Random 40-character password never shown; a password-reset link is sent. Administrators never see or set passwords. |
| "Fermer les sessions" | Manual revocation from the user page. |

Session listing and deletion need `SESSION_DRIVER=database` (the configured value). With another driver, only the remember token is rotated, and `EnsureCompteActif` still blocks deactivated accounts.

## Audit

`journal_audit` (same transaction as the change): `role.attribue`, `role.retire` (with the number of coordinations removed), `coordination.ajoutee`, `coordination.retiree`, `utilisateur.cree`, `.modifie` (field names only), `.active`, `.desactive`, `.lien_reinitialisation`, `.sessions_revoquees`. `user_roles.attribue_par` records who assigned each current role. The user page shows the history.

## Controls and tests

| Risk | Control | Test |
|---|---|---|
| Teacher + coordinator sees more than their scope | Scope checked in `ProgrammePolicy`, list filtered by `visiblesPar` | `RbacTest` "gives a teacher who is also a coordinator exactly…" |
| Coordinator approves or duplicates | Policy checks the target status | same test, `UtilisateursPageTest` (cycle-vie panel) |
| Registrar enters grades | `NotePolicy::create` needs `notes.gerer` | `RbacTest` registrar test |
| Academic admin grants a system role or edits a super admin | `UserPolicy::attribuerRole` | `RbacTest`, `UtilisateursPageTest` |
| Self-escalation | Self-modification forbidden | both files |
| No super admin left | Row locks + check, also on self-deletion | `RbacTest` (service and settings page) |
| Deactivated account keeps a session | `EnsureCompteActif`, `authenticateUsing`, session deletion | `RbacTest` |
| Mass assignment of `actif`, `role`, `user_id` | Not fillable; `prohibited` in requests | `RbacTest`, existing tests |
| Forged id (IDOR) | Coordinator gets 403 on another programme's API, page and journal | `RbacTest` |
| Previous teacher restrictions | Unchanged behaviour | `CompteEnseignantTest` (unchanged, passing) |
| Teacher management by a registrar, coordinator, teacher or super admin | `EnseignantPolicy` (`structure.voir` / `structure.gerer`); the linked account's identity is shown only with `utilisateurs.voir`; API detail exposes `compte_lie` only | `EnseignantApiTest`, `EnseignantsPageTest` |
| Draft editing by a coordinator, registrar, super admin, teacher or student | `ProgrammePolicy::modifier` / `create` (`programmes.gerer`), checked on mount and on every action; status re-checked under lock by `EditionProgrammeService`; UE / ECUE identifiers scoped to the programme (404 otherwise) | `EditionProgrammeTest`, `EditionProgrammePageTest` |
| Class management by a registrar, coordinator or super admin | `ClassePolicy` (`structure.voir` / `structure.gerer`); student list also needs `etudiants.voir` | `ClasseApiTest`, `ClassesPageTest` |

## Not covered yet

- No JSON API for user management. Accounts are managed from the Livewire pages only, which go through the same services and policies.
- Notifications: no notification architecture exists; lifecycle events are only journaled.
- Direct grade management (`notes.gerer`, `/notes`, `/api/notes`) is limited to the historical path (classes without a programme, D11) and journaled (`note.creee|modifiee|supprimee`). Grades of a programme subject are created only by publishing an approved sheet and are read-only there (policy 403, service 422); published ones change only by correction.
- Official authority for source-data corrections (D12): the current rights below are provisional.

## Source-data corrections (D12) — `CorrectionDonneesPolicy`

No new permission or role: the policy reuses `programmes.voir`, `programmes.gerer` and the coordination scope.

| Action | `admin_academique` | `coordinateur` (assigned programme) | `coordinateur` (other programme) | `super_admin` alone, `scolarite`, `enseignant`, `etudiant` |
|---|---|---|---|---|
| View anomalies and corrections | yes, all programmes | yes | no (list filtered by `visiblesPar`, detail 403) | no (403) |
| Propose | yes | yes | no | no |
| Submit for review, cancel | yes | only their own proposals | no | no |
| Approve, reject | yes, except their own proposal when `scolarite.corrections.double_validation` is on | no | no | no |
| Apply | yes | no | no | no |

Enforcement: `permission` middleware on the routes; `Gate::authorize` on mount and on every Livewire action; the proposal resolves its target from the anomalies the account can see (a forged key returns 404) and the service looks the target up inside the programme only; the action name and correction id are `#[Locked]`; every transition re-reads the status under `FOR UPDATE`; self-approval is refused by the policy **and** by the service; no attribute of `corrections_donnees` is mass-assignable. Tests: `CorrectionsPageTest` (six roles, coordinator scope, forged keys, locked action, double validation), `CorrectionDonneesTest`.
- A coordinator who holds no other role sees the "Gestion" menu only if another role grants it; a coordinator who opens a student URL directly gets 403.
- A staff account (for example a coordinator) that requests a non-existent id gets 404 rather than 403. Accounts with no administration permission always get 403.

## Grade sheets (`FeuilleNotesPolicy`, `CorrectionNotePolicy`)

| Action | Who | Extra condition |
|---|---|---|
| View a sheet | `notes.valider` (all) · coordinator of the programme · teacher with an assignment on the subject (current or past) · `notes.voir` **published or locked sheets only** (D-GOV-02) | — |
| View the workflow history and pending corrections | `notes.valider` · coordinator (history only) · teacher of the subject | never `notes.voir` alone (D-GOV-02) |
| Resolve a roster change (D-GOV-03) | `notes.valider` | `soumise`, `en_revue` or `approuvee`; reason required; journaled |
| Create, enter, submit | teacher with a **current** assignment | sheet in `brouillon` |
| Take in review, return with a reason | `notes.valider` or coordinator of the programme | `soumise`/`en_revue`, **not the submitter** |
| Approve | `notes.valider` | `en_revue`, **not the submitter** (also re-checked in the service) |
| Publish, lock | `notes.valider` | `approuvee` → `publiee` → `verrouillee` |
| Request a correction | `notes.valider` (published or locked) · teacher of the subject (published only) | one pending request per entry |
| Decide a correction | `notes.valider` | **never the requester** (D-GOV-01: policy + service, no setting can disable it) |

`scolarite` (`notes.voir`) sees published and locked sheets only — never drafts, submitted or returned sheets, review history or pending corrections (D-GOV-02); `super_admin` has no access. Every transition, draft save and correction is journaled (`feuille.*`).

### Governance decisions (2026-12-06)

- **D-GOV-01 — no self-approval of grade corrections.** `CorrectionNotePolicy::decider` and `CorrectionNoteService::decider` both refuse a decision by the requester. The former `SCOLARITE_NOTES_CORRECTIONS_DOUBLE_VALIDATION` setting was removed: there is no configuration to disable it. (The separate D12 source-data setting `scolarite.corrections.double_validation` is unchanged and still configurable — see "Not covered yet".)
- **D-GOV-02 — least privilege for `scolarite`.** Published/locked sheets only (`FeuilleNotesPolicy::view`, `FeuilleNotesService::visiblesPour`); workflow history (`voirCircuit`) and pending corrections (`voirCorrections`) are hidden.
- **D-GOV-03 — roster snapshot.** On submission each entry records the student's class and active registration (`saisies_notes.classe_id_soumission`, `inscription_id_soumission`). Any later change blocks approval and publication until a `notes.valider` holder resolves it with a reason (`retirer` the entry, or `confirmer` when the student is still in the programme). Resolving on an approved sheet sends it back to review. Journaled as `feuille.ecart_resolu`.

## Academic rules and official results (`RegleAcademiquePolicy`, `ResultatAcademiquePolicy`)

| Action | Who | Extra condition |
|---|---|---|
| View rule versions | `regles_academiques.gerer` or `notes.valider` | — |
| Create / edit a draft version | `regles_academiques.gerer` (`admin_academique`) | draft only; approved versions are immutable |
| Approve a version | `regles_academiques.gerer` | **never its author** (policy + service); retires the previous approved version of the year |
| View a programme's results (preview, explanations, frozen) | `notes.valider` · coordinator of the programme | — |
| Freeze results, recalculate | `notes.valider` | freeze only with an **approved** version; recalculation needs a reason |
| Own official results | student (`/mes-notes`) | frozen active results only, never a preview or simulation |

`scolarite`, `enseignant` and `super_admin` have no access to rules or programme results. All writes are journaled (`regles_academiques.*`, `resultats.figes`, `resultat.recalcule`, `resultat.a_recalculer`).

## Progression workflows (2026-12-07) — `SessionControlePolicy`, `UeCapitaliseePolicy`, `ChoixOptionPolicy`, `DecisionProgressionPolicy`

- **Rules versions**: submission and approval need `regles_academiques.gerer`. Approval is refused (policy **and** service) when the actor created or submitted the version. `super_admin` has no rules permission and no bypass. With a single `admin_academique`, a second approver must be designated formally (role assignment by a `super_admin`, audit-logged).
- **Resit sessions**:
  - Who can do what:
    - Configuration and lifecycle: `notes.valider`.
    - Administrative registration and cancellation: `inscriptions.gerer`, with a motive.
    - Consultation: also the programme's coordinator.
    - Students: register themselves only for their own record, during the period, for eligible elements only.
  - Teachers enter resit grades on resit sheets of the subjects assigned to them, through the unchanged sheet lifecycle.
- **Capitalisation**:
  - Proposal: `notes.valider` or `inscriptions.gerer`.
  - Approval, rejection and revocation: `notes.valider`. The proposer can never decide on their own proposal (policy and service).
  - Teachers and students have no write access.
- **Options**:
  - Group configuration: `programmes.gerer`.
  - Validation, rejection and cancellation with a motive: `inscriptions.gerer`.
  - Students choose and withdraw pending choices for their own record only.
- **Progression**:
  - Consultation: `notes.valider`, `inscriptions.gerer` or the programme's coordinator.
  - Confirmation: `inscriptions.gerer`. A motive is required when the decision differs from the evaluation.
  - Confirmation never creates an enrolment.
- **Enforcement**: every Livewire action calls `Gate::authorize`. Student pages derive the student from the logged-in account, never from a parameter. Every state change is journaled (`JournalAuditService`) with the actor, the student, the motive and the before/after state.
- **Tests**:
  - `tests/Feature/Ui/ProgressionPagesTest.php`: page access for each role, including coordinator scope.
  - `tests/Feature/Academique/ProgressionAcademiqueTest.php`: denied writes.

## Security audit of the progression workflows (2026-12-08)

**Method:** each Livewire action of the new pages was called directly with identifiers belonging to another programme, another session or another student, for each role. Policies were also checked for every role.

**Results, with regression tests:**

| Attack | Result | Test |
|---|---|---|
| Cancel a registration of programme B from the page of programme A | 404 | `IntegrationProgressionTest` "rejects identifiers…" |
| Register a student of programme B from the page of programme A | 404 | same |
| Confirm the progression of a student of another programme | 404 | same |
| Validate a choice belonging to another programme's group | 404 | same |
| Student registers for another programme's session | 403 | same |
| Student cancels another student's registration | 403 | same |
| Student chooses in another programme's group | 403 | same |
| Student withdraws another student's choice | 403 | same |
| `super_admin`, teacher, student or coordinator uses the new write abilities (session create/update, administrative registration, capitalisation decision, choice decision, group configuration, progression confirmation, freezing) | denied | "denies every new workflow operation…" |
| Coordinator writes | read only, enforced server-side | "marks a confirmed decision…", `ProgressionPagesTest` |
| Self-approval of a capitalisation or of a rules version | refused (policy and service) | earlier suites |
| Repeated decision | refused under lock | "refuses repeated decisions…" |
| Duplicate registration, active capitalisation, active progression decision or resit sheet | refused by partial unique indexes (SQLSTATE 23505, PostgreSQL) | same |

**Fixed:**
- Configuration and decision modals were rendered for users who could not use them. The server already refused the action. The modals are now rendered only when authorised.
- Staff could cancel a resit registration of a closed session through the service. This is now refused.

**Audited, no change needed:**
- Mass assignment: the new models use `$guarded = ['*']` and are written only with `forceFill` in services.
- Locked Livewire properties hold the selected identifiers; free-text properties are validated in the services.
- Student pages derive the record from the account.
- No file or export endpoint exists in these workflows.

**Accepted exposure:** on the resit page, eligibility reasons show the ECUE average taken from **official frozen** results. That page is open to `notes.valider`, `inscriptions.gerer` and the programme's coordinator. Scolarité therefore sees official averages needed for registration decisions, never unpublished grades.

## Teacher and student portals (2026-12-08)

- No new permission. Teacher access to students goes through current assignments only (`EspaceEnseignantService::etudiants/peutVoir`). The `matiere` filter applies only to a subject the teacher teaches, and opening an out-of-scope student returns 404. Pages never show student e-mails.
- Every gradebook action still goes through `FeuilleNotesPolicy` (`saisir` refuses entry after submission and on an ended assignment) and `FeuilleNotesService`.
- Student pages derive the student record from the account, never from a parameter. The `Mes notes` detail only opens a result that belongs to the student (`basculerDetail` ignores any other id). Unpublished sheets are never read (`publieesPour`). A pending recalculation is shown as "En cours de révision", never as final.
- Demo data (`DemoPortailsSeeder`): refuses production, refuses a second run, generates a random password shown once, creates no rules version, frozen result or decision.
- Tests: `tests/Feature/Portails` (scenarios A–E, IDOR, isolation, seeder guards).

## Account lifecycle and onboarding (2026-12-09) — see `ACCOUNTS_AND_ONBOARDING.md`

- **Provisioning:**
  - Creating a student or teacher record creates a **new** account with only the matching role, in the same transaction. This needs `etudiants.gerer` or `structure.gerer`, the same permission as creating the record.
  - Existing accounts are never matched by e-mail, merged or given roles.
  - Record pages act only on the account derived from the record (`gererCompte`), so no id is accepted from the client.
- **Invitations:**
  - 256-bit token, only its SHA-256 hash stored; single use, locked on consumption.
  - Separate expiry; one pending invitation per account (partial unique index); resending revokes the previous one.
  - Link built on `app.url` (not the request host).
  - Public endpoint for guests only, `throttle:activation` (10/min/IP), with the same response for every unusable token.
  - Never logs the user in; never sends a password.
- **Resend or revoke from Utilisateurs:** `UserPolicy::gererInvitation` (`utilisateurs.gerer`, anti-escalation rules, never one's own account). The holder of a record permission can only resend the invitation of that record's account.
- **Password reset:** unchanged (Fortify, 60 min). A reset or a legacy login marks the account as activated and revokes pending invitations; it never touches academic records.
- **Disabling an account or changing its e-mail** revokes the pending invitation. A disabled account can neither log in nor activate.
- **Self-deletion:** refused for an account linked to an academic record (it used to silently unlink the record).
- **Database:** `users.email` is unique ignoring case (`users_email_lower_unique`).
- **Tests:** `tests/Feature/Comptes/CycleVieCompteTest.php`.
