# Security and permissions

## Model (since 2026-12-05)

| Concept | Where | Notes |
|---|---|---|
| Identity | `users` | One account per person. `actif` (deactivation without deletion). |
| Academic profiles | `enseignants.user_id` (D09) | A teacher record is linked to at most one account, by an explicit admin action. Students have no account link yet. |
| Roles | `user_roles (user_id, role)` | **Several roles per account.** Values are a closed list (`App\Enums\Role` + CHECK `user_roles_role_valide`). |
| Permissions | `App\Enums\Permission` | Atomic actions (`etudiants.gerer`, `programmes.coordonner`…). Mapping role → permissions is `Role::permissions()`. |
| Resource scope | `programme_coordinateurs (programme_id, user_id)`, `enseignants.user_id` | A permission never opens every resource: Policies also check the scope. |

**Why role and permission definitions live in code, not in tables.** The brief forbids an editor that would let an administrator grant themselves arbitrary privileges. A versioned enum is reviewed with the code, cannot be changed at runtime, and needs no extra tables or package. Assignments, which do change at runtime, are in the database with FKs, a CHECK and the audit log. Adding a role means editing `Role`, then a migration of the CHECK.

**No package.** Spatie Laravel Permission is not installed. It would have added runtime-editable roles and permissions (the risk above), a cache layer and a second naming scheme, for no capability the app needs.

## Roles (technical proposals, not the university's official structure)

| Role | Permissions | Scope |
|---|---|---|
| `super_admin` | Accounts (view, manage), assign all roles | System only: **no academic right on its own**. |
| `admin_academique` | Students, registrations, grades, structure, all programmes (draft creation and editing, full lifecycle), statistics, view accounts, assign academic roles | All academic resources. |
| `scolarite` | Students, registrations, view grades, view structure, statistics | All students. Cannot enter grades or touch programmes. |
| `coordinateur` | `programmes.coordonner` | **Only the programmes assigned in `programme_coordinateurs`**: view, journal, submit for review; view anomalies, propose source-data corrections and submit or cancel their own (D12, provisional). Never approves, validates, archives, duplicates, or decides on / applies a correction. |
| `enseignant` | `affectations.voir_siennes` | Only the assignments of the linked teacher record (`/api/mes-affectations`). |
| `etudiant` | none | Default, least privilege. |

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

1. **Route groups** — `permission` middleware (`EnsureUserHasPermission`): the admin group needs at least one administration permission; the teacher group needs `affectations.voir_siennes`. It runs before route-model binding, so an account with no right gets 403, never 404.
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
- Student-facing access (`etudiant` role): no student ↔ account link yet.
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
