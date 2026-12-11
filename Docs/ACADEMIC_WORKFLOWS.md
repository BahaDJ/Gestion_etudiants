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

## Draft programme editor — `EditionProgrammeService`

The editor (`/programmes/{id}/edition`) changes a programme's identity (level, specialty, year), its UEs and its ECUEs. It is the only UI write path for programme content.

| Rule | Behaviour |
|---|---|
| Editable statuses | **`brouillon` and `a_corriger` only**. `en_revue`, `approuve`, `valide` and `archive` are refused with a message. This is stricter than `structureModifiable()`, which still lets services edit an active programme under the grade lock (D17, unchanged). |
| Concurrency | Each operation locks the programme row (`FOR UPDATE`, the same lock as `changerStatut`) and re-reads its status inside the transaction. A submission for review cannot slip in between the check and the write. |
| Validation | Done once, in `ProgrammeService` (shared UE rules, existing ECUE rules). Semester must belong to the level; changing the level is refused while UEs fall outside it. Unique UE code per programme, unique subject and order per UE, unique (specialty, year, level). Coefficient > 0 with two decimals at most, hours ≥ 0, credits 0–60. These are the existing technical limits, not academic rules. Blank values stay NULL (never 0). |
| Deletions | A UE is deleted only when it is empty. An ECUE is removed with its evaluation rules, and refused when grades or teacher assignments reference it. The subject (`matieres`) itself is never deleted. |
| Correction workflow | `a_corriger` → edit in the editor → submit again (`en_revue`) from the programme page. |
| Creation | "Nouveau brouillon" on the programme list (`ProgrammeService::creer`): level required, specialty and year optional until approval. |

Not editable in the editor: evaluation rules (weights: "Pondérations" panel of the programme page, through `RegleEvaluationService::definir`, journaled), `statut_donnees` / anomalies of imported data and the imported-value snapshot (handled by the D12 correction workflow below), source codes. The editor can still change a value directly in a draft; the original imported value stays in `valeurs_importees`, and an open correction on that field then ends in conflict instead of overwriting the new value.

Audit (target = the programme, shown in the lifecycle panel): `programme.cree`, `programme.modifie` (field names), `programme.unite_ajoutee`, `programme.unite_modifiee`, `programme.unite_supprimee`, `programme.ecue_ajoutee`, `programme.ecue_modifiee`, `programme.ecue_retiree` (with the number of rules removed). Status changes remain `programme.statut`.

Authorization: `programmes.gerer` (academic administrator). Coordinators stay read-only on their assigned programmes (pending decision). There is no JSON write endpoint for programme content.

## Source-data corrections (D12) — `CorrectionDonneesService`, `DetectionAnomaliesService`

Pages: `/corrections` ("Anomalies et corrections": anomaly dashboard and correction list) and `/corrections/{id}` (detail, review, application, history). Also linked from the programme page and the sidebar. **No JSON API**: like the draft editor, the workflow is only exposed through Livewire pages, which call the same services.

### Four kinds of value, never mixed

| Value | Where | Written by |
|---|---|---|
| Original imported value | `unites_enseignement.valeurs_importees`, `programme_matieres.valeurs_importees` (jsonb snapshot of the correctable fields) | `ImportProgrammeOfficielService`, once, when the row is created. Never updated. `NULL` for rows created by hand or imported before the column existed (nothing is reconstructed). |
| Current value | the column itself (`coefficient`, `heures_td`…) | the draft editor, or an applied correction |
| Value observed at proposal time | `corrections_donnees.valeur_initiale` | `proposer()` |
| Proposed / applied value | `corrections_donnees.valeur_proposee` (applied when the status is `appliquee`, with `applique_par` / `applique_le`) | `proposer()` / `appliquer()` |

The import's anomaly codes (`anomalies`), `source_document` and `source_section` are never modified. Values are compared in a canonical text form (`App\Support\ChampsCorrigeables`: `2` = `2.00`, empty = `NULL`), never as floats.

### Anomaly detection (computed, never stored)

`DetectionAnomaliesService` recomputes the list on every read, for the programmes the account may see (`Programme::visiblesPar`). Nothing is persisted, so a refresh never creates duplicates. Each anomaly has a stable key `type:id:CODE`. Two sources only:

1. **Import** — the codes recorded in the official files (`AnomalieAcademique`, 21 codes). Evidence: document and section.
2. **Objective checks on stored values** (no academic rule invented): UE or ECUE coefficient empty (`COEFFICIENT_UE_ABSENT`, `COEFFICIENT_ECUE_ABSENT`); ECUE §3.1 code different from the stored annex code (`CODE_ANNEXE_DIFFERENT`); the same ECUE code on several ECUEs of the programme (`CODE_ECUE_DUPLIQUE`). The same code from both sources is shown once, as "Fiche et constat".

| Classification (`AnomalieAcademique`) | Meaning | Correctable here |
|---|---|---|
| `nature() = correction` | a value is unconfirmed or contradictory; `champs()` lists the fields in doubt | yes: confirm or correct each field |
| `nature() = decision` | weights (`PONDERATIONS_*`) or optional-unit choice rule (`UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE`) | no. Weights are resolved only by verified evaluation rules (D15); the choice rule waits for D07 |
| `nature() = signalement` | identification difference kept as a trace (D14), e.g. annex title | no (information) |
| `gravite()` | `elevee` when an academic value is in doubt (`affecteLesValeursAcademiques()`), else `faible` | — |

State of an anomaly: `ouverte`, `en_cours` (a correction is open on one of its fields), `resolue` (every field has an applied correction, or the weights are verified), `decision`, `information`. Structural validation errors are not anomalies: the editor and the database refuse them (Form Request rules, CHECK constraints).

### Lifecycle (`StatutCorrection::transitionsPossibles()`)

| From | To | Who | Notes |
|---|---|---|---|
| — | `proposee` | `programmes.gerer`, or coordinator of the programme | Field from the closed list, value checked with the editor's rules, reason required; programme must be `brouillon` or `a_corriger`. One open correction per field and record (partial unique index). A proposal equal to the current value is a **confirmation**. |
| `proposee` | `en_revue` | `programmes.gerer`, or the coordinator who proposed it | Value re-checked: changed → `conflit` |
| `en_revue` | `approuvee` / `rejetee` | `programmes.gerer` (not the author if `scolarite.corrections.double_validation`) | Rejection requires a reason. Approval re-checks the value (changed → `conflit`) and writes nothing to the programme. |
| `approuvee` | `appliquee` | `programmes.gerer` | See "Application" |
| `proposee`, `en_revue`, `approuvee` | `annulee` | `programmes.gerer`, or the coordinator author | Kept, never deleted |
| `proposee`, `en_revue`, `approuvee` | `conflit` | automatic | Target value changed or target deleted. Terminal: never rebased; a new proposal on the current value is needed |

`rejetee`, `appliquee`, `annulee` and `conflit` are terminal. Every transition locks the correction row (`FOR UPDATE`) and re-reads its status, so two concurrent decisions cannot both succeed, and an applied correction cannot be applied again.

### Application (`appliquer`)

In one transaction: lock the correction and check `approuvee`; lock the programme and require `brouillon` / `a_corriger`; lock the target row; check that it still exists and that its current value equals `valeur_initiale` (otherwise `conflit`, nothing written); write the value **through `EditionProgrammeService`** (same validation, the same programme lock, the grade lock and the `programme.unite_modifiee` / `ecue_modifiee` journal); mark the correction `appliquee` with actor and time; set the record's `statut_donnees` to `verifie` when every import anomaly that questions an academic value is resolved; journal `correction.appliquee` (before / after) on the correction and `programme.correction_appliquee` on the programme. A validation error (for example a duplicate UE code) or a programme that left the draft states rolls everything back: the correction stays `approuvee`.

### Safety

- Only `brouillon` and `a_corriger` programmes accept corrections. A programme that is active (`valide`), approved, archived or in review is refused, so classes, registrations, grades and teacher assignments are never reached. Grades only exist on active programmes, which never return to draft.
- The title of an ECUE is not correctable: it belongs to the subject (`matieres`), shared between programmes (D14).
- If the editor deletes the targeted UE or ECUE, the correction keeps its history (`SET NULL` and `cible_libelle`). An open correction on it ends in `conflit`.
- Re-importing never overwrites anything (create-only import). After an applied correction, the import report lists the field as a divergence, which is expected.

Audit actions (target = the correction): `correction.proposee`, `.soumise`, `.approuvee`, `.rejetee`, `.annulee`, `.conflit`, `.appliquee`; on the programme: `programme.correction_appliquee`.

**Provisional, pending institutional confirmation (D12):** who has authority to approve (today `programmes.gerer`, i.e. academic administrators); whether coordinators may propose (today yes, on assigned programmes only); whether separation of duties is mandatory (`SCOLARITE_CORRECTIONS_DOUBLE_VALIDATION`, off by default, as decided in `ACADEMIC_DECISIONS_RESOLVED.md`).

## Programme duplication (D01) — `ProgrammeService::dupliquer`

- Creates a new `brouillon` in the target year (active years only). UE, ECUE and evaluation rules are copied.
- `programme_source_id` keeps the provenance. The source programme is never modified.
- Rows are copied with `replicate()`: `statut_donnees`, `anomalies` and `valeurs_importees` keep their JSON form. Before 2026-12-05, copying through `create()` double-encoded `anomalies` into a JSON string; programmes duplicated before then may hold that string and should be checked. Corrections are not copied: they belong to the source rows.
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

## Teacher profiles — `EnseignantService`

| Operation | Rules |
|---|---|
| Create | `nom`, `prenom` (≤ 100, normalised), `email` (valid, ≤ 255, lower-cased, unique case-insensitively). `actif` and `user_id` are refused. **No account is created** and nothing is matched by e-mail. |
| Edit | Only `nom`, `prenom`, `email` of the profile. Never touches the linked account, its roles, the assignments or the subjects. |
| Deactivate / reactivate | Deactivation is **refused while an assignment is current or upcoming** (no end date, or end date ≥ today): no assignment is closed automatically; replace the teacher from the programme first. The linked account is not deactivated. An inactive profile receives no new assignment (`AffectationEnseignantService`) and loses the teacher area (`/api/mes-affectations` returns 403). |
| Delete | **Not offered** (no route). FKs from `affectations_enseignants` and `matieres` are `RESTRICT`. |

Audit: `enseignant.cree`, `enseignant.modifie` (field names), `enseignant.desactive`, `enseignant.active`, plus `enseignant.compte_lie` / `enseignant.compte_delie`.

Assignments are created and replaced only from the programme page (`programmes.affectations`, `AffectationEnseignantService`): the teacher page shows the full history read-only, with links to the programmes, and the subjects the teacher is responsible for (`matieres.enseignant_id`, deprecated column, read-only here).

- UI: `/enseignants`, `/enseignants/{id}` (sidebar "Académique").
- API: see `GRADES_AND_RESULTS.md`.

## Teacher account (D09) — `CompteEnseignantService`

Since 2026-12-09, creating a teacher record provisions its account automatically (`ProvisionnementCompteService`; see `ACCOUNTS_AND_ONBOARDING.md`). Explicit linking below remains the only way to attach an **existing** account (never by e-mail).

`lier` requires a user with the `enseignant` role and enforces one profile per account. `delier` removes the link and keeps the profile, its assignments and the account. Both need `structure.gerer`. From the teacher page, the list of eligible accounts (active, role `enseignant`, no profile yet) also needs `utilisateurs.voir`, and each action goes through a confirmation dialog.

Interfaces:
- API: `PUT|DELETE /api/enseignants/{id}/compte`.
- UI: the teacher page and the user page.
- Teacher area: page `/mes-affectations` and `GET /api/mes-affectations`. The teacher is always derived from the logged-in account; no student data is shown.
