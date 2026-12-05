# Database integrity

Verified on PostgreSQL 18.6 (the local test database). CI uses `postgres:16`. Every migration refuses to run on any engine other than PostgreSQL.

## Constraints added on 2026-12-04 (additive migrations `2026_12_04_*`)

| Constraint | Guarantees |
|---|---|
| `inscriptions_une_active_par_etudiant` (partial unique index `WHERE statut = 'active'`) | At most one active registration per student, even under concurrent writes. |
| `inscriptions_active_sans_fin` CHECK `(statut = 'active') = (date_fin IS NULL)` | An active registration has no end date; a closed one always has one. |
| `inscriptions_dates_valides`, `inscriptions_statut_valide` | Dates are ordered; the status comes from a closed list. |
| FKs on `inscriptions` (`RESTRICT`) and `notes.inscription_id` | A registration that carries grades cannot be deleted. |
| `enseignants_user_id_unique` and FK `ON DELETE SET NULL` | One profile per account. Deleting an account unlinks the profile without deleting it. |
| `enseignants_email_lower_unique` (existing) | Teacher management relies on it for duplicate profiles; `EnseignantService` turns a concurrent violation into a 422. No migration was needed for teacher management. |
| `programmes_statut_valide` (extended) | The lifecycle statuses. This is a superset of the old list: no existing row changes. |
| `programmes_valide_exige_specialite_et_annee` (extended to `approuve`) | An approved or active programme always has a specialty and a year. |
| `programmes.programme_source_id` FK `RESTRICT` | A source programme cannot be deleted while copies reference it. |
| `journal_audit.user_id` FK `ON DELETE SET NULL` | Deleting an account keeps the trace of its actions. |

Each constraint is exercised in the tests, with `sqlState()` assertions on `23505` and `23514`.

Rollback: `migrate:rollback --step=4` was run on the test database and succeeded. The `down()` of `extend_programme_lifecycle` deliberately **fails** if a programme already uses a new status: no data is silently rewritten.

## Constraints added on 2026-12-05 (RBAC, migration `2026_12_05_100000_create_user_roles_tables`)

| Constraint | Guarantees |
|---|---|
| `user_roles` PK `(user_id, role)` | A role is assigned at most once per account. |
| `user_roles_role_valide` CHECK | Only the six catalogue roles can be stored. |
| `user_roles.user_id` FK `ON DELETE CASCADE` | Deleting an account removes its assignments (the audit log keeps the trace). |
| `user_roles.attribue_par`, `programme_coordinateurs.attribue_par` FK `ON DELETE SET NULL` | The assigner's deletion does not erase the assignment. |
| `programme_coordinateurs` PK `(programme_id, user_id)`; `programme_id` FK `RESTRICT`; `user_id` FK `CASCADE` | A programme with coordinators cannot be deleted silently. |
| `users.actif` NOT NULL DEFAULT true | Every existing account stays active after the migration. |

Data migration: `users.role` → `user_roles` (`admin` → `super_admin` + `admin_academique`). `users.role` and its CHECK are untouched. Exercised by `RbacTest` (down, insert legacy rows, up, compare).

The "last active super administrator" rule is cross-row, so it is enforced in `RoleService` with `SELECT … FOR UPDATE` on the active super administrators, not by a constraint.

## Constraints added on 2026-12-05 (D12, migrations `2026_12_05_110000_create_corrections_donnees_table`, `2026_12_05_110100_add_valeurs_importees_to_academic_tables`)

Both migrations are additive. `valeurs_importees` (jsonb, nullable) is added to `unites_enseignement` and `programme_matieres`; existing rows keep `NULL` (no snapshot is invented after the fact).

| Constraint | Guarantees |
|---|---|
| `corrections_donnees_cible_coherente` CHECK | `cible_type` is `unite` or `ecue`, and only the matching FK may be set (both may be `NULL` once the target is deleted). |
| `corrections_donnees_champ_autorise` CHECK | Only the closed field list of the target type (`ChampsCorrigeables::UE` / `::ECUE`). |
| `corrections_donnees_statut_valide` CHECK | The seven statuses of `StatutCorrection`. |
| `corrections_donnees_motif_non_vide`, `_rejet_motive`, `_conflit_motive` CHECK | A proposal, a rejection and a conflict always carry a reason. |
| `corrections_donnees_decision_datee`, `_application_datee` CHECK | Approved, rejected and applied rows have a decision date; applied rows have an application date. |
| `corrections_donnees_ue_ouverte_unique`, `_ecue_ouverte_unique` (partial unique indexes on open statuses) | At most one open correction per field of a record, even under concurrent proposals. |
| `programme_id` FK `RESTRICT`; `unite_enseignement_id`, `programme_matiere_id` FK `ON DELETE SET NULL` (+ `cible_libelle`) | The draft editor can still delete a UE / ECUE; the correction history survives, and an open correction on a deleted target can only end in conflict. |
| `propose_par`, `revise_par`, `applique_par` FK `ON DELETE SET NULL` | Deleting an account keeps the correction trace, like `journal_audit`. |

Cross-row rules (transition map, value unchanged since the proposal, programme still in draft, author ≠ reviewer under double validation) are enforced in `CorrectionDonneesService` under `SELECT … FOR UPDATE`.

## D16 findings

- `btree_gist` 1.8 is installed. The exclusion constraint `affectations_enseignants_sans_chevauchement` is present in the test database. Where the extension is missing, the migration falls back to the service-level check (existing behaviour).
- The deferred trigger "the weights of a `verifie` configuration sum to 100" is **not added yet**. `RegleEvaluationService` guarantees it and re-checks it at every calculation. Plan: a `CONSTRAINT TRIGGER … DEFERRABLE INITIALLY DEFERRED` with a dedicated PostgreSQL test (milestone 8).

## Application-level checks (cross-table, so not expressible as a simple constraint)

- A class programme must belong to the year of the registration.
- The structure is frozen depending on the programme status. The draft editor is stricter (`brouillon` / `a_corriger` only) and re-checks the status under the programme row lock. It relies on the existing unique constraints (`unites_enseignement_programme_code_unique`, `programme_matieres_unite_matiere_unique`, `programme_matieres_unite_ordre_unique`, `programmes_specialite_annee_niveau_unique`) and `RESTRICT` foreign keys; no migration was added.
- Archiving is refused while registrations are active.
- A registration that carries grades cannot be cancelled.
