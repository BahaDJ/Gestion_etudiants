# Security and permissions

## Roles (existing `UserRole`)

| Role | Access today |
|---|---|
| `admin` | All administration: web pages and `/api/*` under the `role:admin` group. |
| `enseignant` | `GET /api/mes-affectations` only. Every other route returns 403. |
| `etudiant` | Nothing beyond the authenticated settings pages. This is the default role (least privilege). |

`role` is **not fillable**: it cannot be mass-assigned from a request. Only `user:create-admin` and code that writes it explicitly can change it.

The finer roles proposed in the brief (registrar, programme coordinator, academic administrator, super-administrator) are **not created yet**. See `IMPLEMENTATION_ROADMAP.md`, milestone 5.

## Two layers on every route

1. Coarse layer: the `role:` middleware (`EnsureUserHasRole`) on each route group.
2. Fine layer: Policies, checked in Form Requests (`authorize()`), in controllers (`Gate::authorize`) and in **every Livewire action**.

New Policies and abilities:
- `ProgrammePolicy::changerStatut` and `::dupliquer`.
- `InscriptionPolicy` (`viewAny`, `create`, `cloturer`).
- `EnseignantPolicy::gererCompte`.

## Controls specific to the new workflows

| Risk | Control | Test |
|---|---|---|
| A teacher reads another teacher's assignments | The teacher is derived from the session (`$request->user()->enseignant`). The endpoint takes no identifier. | `CompteEnseignantTest` "shows a teacher only their own assignments" |
| An unlinked or inactive teacher | 403 | "refuses the teacher area…" |
| An account linked to two profiles | Unique index plus a service check | "enforces one teacher profile per account…" |
| `user_id` injected through mass assignment | `user_id` is not fillable | same test |
| Closing another student's registration through a forged id (IDOR) | `Inscription::where('etudiant_id', …)->findOrFail` in the component | `WorkflowsAcademiquesPageTest` "closes only registrations of the displayed student" |
| `programme_id` or `statut` supplied by the client when registering | `prohibited` rules; the programme is derived from the class | `InscriptionTest` (API) |
| A forbidden transition sent from the browser | The transition graph is enforced server-side | "refuses an impossible transition…" |
| Two concurrent writes | `lockForUpdate` on the student, programme or registration; one active registration guaranteed by the database | — |
| Actions without a trace | `journal_audit`, written in the same transaction. The API exposes the author's name, never their e-mail or id. | `CycleVieProgrammeTest` |

## Not yet covered

- User administration: invitations, activation, session revocation, protecting the last administrator.
- Correction-approval permissions (D12).
- Student-facing access.

All three are planned in milestone 5. No security claim here covers them.
