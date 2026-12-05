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

## Teacher account (D09) — `CompteEnseignantService`

`lier` requires a user with the `enseignant` role and enforces one profile per account. `delier` removes the link. Both are admin-only.

Interfaces:
- API: `PUT|DELETE /api/enseignants/{id}/compte`.
- Teacher area: `GET /api/mes-affectations`. The teacher is always derived from the logged-in account.
