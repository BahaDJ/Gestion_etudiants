# Academic workflows

All writes go through a service. Every service listed here writes its audit entry inside its own transaction.

## Programme lifecycle (D17) — `ProgrammeService::changerStatut` / `valider`

```
brouillon ──► en_revue ──► approuve ──► valide ──► archive
                 ▲   │          │
                 │   ▼          ▼
               a_corriger ◄─────┘
```

| Transition | Conditions |
|---|---|
| any allowed edge | Defined once, in `StatutProgramme::transitionsPossibles()`. |
| → `a_corriger` | A reason is mandatory. |
| → `approuve`, → `valide` | The programme needs a specialty, a year and at least one UE. |
| → `archive` | Refused while active registrations reference the programme. |
| Direct activation (`valider`) | Single-approver provisional workflow: allowed from `brouillon`, `a_corriger` or `approuve`. When `scolarite.programmes.revue_obligatoire` is true (env `SCOLARITE_REVUE_PROGRAMME_OBLIGATOIRE`), it is allowed only from `approuve`. |

The structure is frozen in `en_revue`, `approuve` and `archive` (`ProgrammeService::verifierStructureModifiable`, also called by `RegleEvaluationService::definir`).

Interfaces:
- UI: the "Cycle de vie" panel on the programme page.
- API: `POST /api/programmes/{id}/statut`, `GET /api/programmes/{id}/journal`.

## Programme duplication (D01) — `ProgrammeService::dupliquer`

- Creates a new `brouillon` in the target year (active years only). UE, ECUE and evaluation rules are copied.
- `programme_source_id` keeps the provenance. The source programme is never modified.
- Duplicating twice into the same (specialty, year, level) returns a 422.

Interfaces:
- UI: "Dupliquer vers une année".
- API: `POST /api/programmes/{id}/duplication`.

## Registration (D08) — `InscriptionService`

| Action | Effect |
|---|---|
| `inscrire` | Refused if the student already has an active registration, if the class is inactive, or if the class programme belongs to another year. It sets the student's current class. |
| `changerClasse` (called by `EtudiantService::modifier`) | The registration becomes `transferee`, and a new registration starts in the same year. Without a registration, only the current class changes (legacy behaviour). |
| `cloturer` | `terminee` or `annulee`. Cancelling is refused if grades reference the registration. The current class is unchanged. |
| `initialiser` (command `academic:inscriptions:initialiser --annee= [--dry-run]`) | Creates one registration per student who has none, for the year given explicitly. It reports the students it skips. |

No promotion or repetition rule is applied automatically.

Interfaces:
- UI: the "Inscriptions" section of the student profile.
- API: `GET|POST /api/etudiants/{id}/inscriptions`, `POST /api/inscriptions/{id}/cloture`.

## Class management — `ClasseService`

| Operation | Rules |
|---|---|
| Create | `code` (≤ 30, letters, digits, `-`, `.`, spaces; unique case-insensitively, index `classes_code_lower_unique`) and `nom` (≤ 100), both normalised (trimmed, inner spaces collapsed). Optional `programme_id`: **validated programmes only**, attached through `ProgrammeService::rattacherClasse`. Never creates a year or a programme. |
| Edit | Only the fields sent change. A first programme attachment is always possible. Changing or removing the programme of a class that already has students or registrations is **refused**: their registrations and grades depend on it, so create a new class instead. Past registrations keep their own `programme_id`. |
| Archive / reactivate | `actif = false`. Refused while the class has **active registrations**. An archived class accepts no new registration (`InscriptionService`). Students, history and grades are kept. |
| Delete | **Not offered** (no route). FKs from `etudiants`, `inscriptions` and `notes` are `RESTRICT`. |
| Enrol a student | From the class page, only students **without** an active registration are proposed; the call is `InscriptionService::inscrire` (locks, D08 checks, audit). A student already registered changes class from their profile (transfer). No automatic promotion. |

Audit: `classe.creee`, `classe.modifiee` (field names), `classe.archivee`, `classe.reactivee`, plus the existing `classe.programme_rattache` and `inscription.creee`.

Authorization: `structure.voir` (read: academic administrator, registrar), `structure.gerer` (write: academic administrator), `inscriptions.gerer` (enrol: academic administrator, registrar). The student list on the class page also requires `etudiants.voir`. No new permission was added. Super administrators, coordinators, teachers and students have no access.

- UI: `/classes`, `/classes/{id}` (sidebar "Académique").
- API: see `GRADES_AND_RESULTS.md`.

## Teacher account (D09) — `CompteEnseignantService`

`lier` requires a user with the `enseignant` role and enforces one profile per account. `delier` removes the link. Both are admin-only.

Interfaces:
- API: `PUT|DELETE /api/enseignants/{id}/compte`.
- Teacher area: `GET /api/mes-affectations`. The teacher is always derived from the logged-in account.
