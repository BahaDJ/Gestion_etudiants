# Teacher and student portals: demo guide

This guide is for the supervisor demonstration of the teacher and student portals.

**Status: every scenario below is covered by automated tests (`tests/Feature/Portails`). None of it has been checked in a real browser yet.** Before the demo, walk through the checklist in section 5.

## 1. Launch locally

```bash
composer install && npm install      # first time only
npm run build                        # or `composer run dev` (server + queue + Vite)
php artisan serve                    # http://127.0.0.1:8000
```

The database is PostgreSQL. Apply pending migrations only after taking a backup (see `IMPLEMENTATION_ROADMAP.md`, Milestone 11). Migration `2026_12_08_100000` is still pending, but the portals work without it.

## 2. Demo data (development only)

### 2.1 Full establishment: `php artisan demo:populate` (recommended)

Populates the **current** database without deleting or modifying anything that already exists. It is idempotent: a second run creates nothing. It runs in a single transaction and refuses to run in production.

1. Take a backup first (`pg_dump -Fc -f before_demo.dump <database>`).
2. Set `DEMO_PASSWORD` in `.env` (or pass `--password=…`). Every account created gets this password, hashed. Existing accounts are never changed.
3. Run `php artisan demo:populate`. It prints a created/skipped count for each entity and writes the credentials to `DEMO_CREDENTIALS.md`, which Git ignores.

What it creates, all through the application services, under the `fst-demo.test` / `etud.fst-demo.test` e-mail domains:

- 2 spécialités (`LSI`, `LMA`) and 4 VALID programmes for the current year (LSI L1/L2/L3, LMA L1), with 28 UE and 51 ECUE. Weightings are verified (CC/EF 40/60, 30/70 or 100 % CC).
- 8 classes of 9 to 12 students (84 students). Each student has an active enrolment and an activated account.
- 12 teachers with accounts. Every ECUE is assigned to one of them. Rim Ben Youssef also coordinates L2 and L3.
- 3 administration accounts: super-admin + admin académique, admin académique (the sheet reviewer), and scolarité.
- 76 grade sheets for the first semester of each level, following the real lifecycle. 72 are published (about 1,500 grades). 1 is submitted, 1 is in review, 1 was returned to the teacher with a reason, and 1 is a partial draft. Each student has a stable performance profile, so averages range from struggling to excellent.
- 2 pending grade-correction requests, and one open L3 S6 options group in which 10 student choices await validation.

It deliberately creates **no** academic rules version, frozen result, resit session or progression decision: those require institutional values (D02–D08). Averages, mentions and admission status shown in the app are the indicative ones from `ResultatEtudiantService`.

### 2.2 Portal-only scenario: `DemoPortailsSeeder`

The demo data comes from `Database\Seeders\DemoPortailsSeeder`. `DatabaseSeeder` never calls it, so you must run it explicitly.

1. **Take a backup first.** Resetting the demo data means restoring that backup.
   ```bash
   pg_dump -Fc -f before_demo.dump <database>
   pg_restore --list before_demo.dump | head    # check the dump is not empty
   ```
2. Run the seeder:
   ```bash
   php artisan db:seed --class=DemoPortailsSeeder
   ```
3. The command prints the shared password **once**, along with the accounts. No credentials are stored in the code.

**Safety guards:**
- The seeder refuses to run in production.
- It refuses to run a second time. Re-create the data by restoring the backup.
- It never modifies existing rows. Everything sits under a dedicated speciality `DEMO`, class `DEMO-L1` and e-mails ending in `@exemple.test`.
- It reuses the academic year `AAAA-AAAA+1` if that year already exists.

**What it creates:**

| Item | Content |
|---|---|
| Accounts | `admin.demo@` (administrateur académique: review and publication), `enseignant.demo@` (Leila Mansour), `etudiant.demo@` (Sarra Ben Ali), `etudiant2.demo@` (Mehdi Jaziri) |
| Structure | Valid L1 programme; UE1 (Algorithmique 40 % CC / 60 % EF, Programmation 100 % EF); UE2 (Mathématiques discrètes 30/70); two optional S2 UEs |
| Assignments | Algorithmique and Programmation are current. Mathématiques ended a week ago (read-only history) and was taken over by a colleague. |
| Sheets | Created through the real lifecycle (`FeuilleNotesService`): teacher submits, then the admin account reviews, approves and publishes. Algorithmique DS 1 is **published**. Algorithmique Examen final was **returned** with a reason. Programmation Examen final is a **draft** with 2 of 6 grades. Mathématiques DS 1 is **published** (history). |
| Options | Group "Langue et communication" (S2, 1 choice), open for 30 days. No choice is made for the students. |

**What it deliberately does not create:** no academic rules version, no frozen result, no resit session and no progression decision. These require institutional values (D02–D08) and approval by two people. Scenario E is therefore played manually (section 4), or through the automated tests, which use labelled test fixtures.

## 3. Feature status

**Fully implemented and tested (automated):**

| Feature | Notes |
|---|---|
| Teacher dashboard | Subjects, programmes, classes, students, sheets by status, sheets to correct, resit sessions. Counts only the teacher's own scope. |
| My assignments | Year, status and actions; history is read-only. |
| Mes étudiants | Search, filter by taught subject, pagination, per-student entries. Out-of-scope students get a 404 (IDOR). No e-mail is shown. |
| Gradebook | Draft → submission → review → return → correction → resubmission, using only `FeuilleNotesService`. Explicit errors (missing entries, unverified configuration). |
| Sheet tracking | Status, matière and "Contrôle uniquement" filters; "À corriger" filter; submission date; return reason. |
| Resit sheets (teacher) | Section "Sessions de contrôle en cours": create or open the single resit sheet. Only registered students. The main-session result stays unchanged. |
| Student dashboard | Identity, class, programme, year; official results (resit preferred); latest published grades; expected actions (resit registration, choices); confirmed decision. |
| Profile (Mon dossier) | Read-only: dossier number, name, e-mail, class, programme, year, enrolment history. |
| Mes notes | Published grades only; year, semester and session filters; Session column; UE/ECUE breakdown of the frozen result (average, weight, decision, capitalised UEs, explanation when unavailable); "En cours de révision" notice. |
| Mon parcours | Credits per UE (acquis, compensation, capitalisé, indéterminé); history of official results per year (main session and after resit); explanations when something is undetermined or awaiting recalculation; resit registration and withdrawal; option choices. |
| Demo seeder | Production guard, refuses a second run, creates no decisions. |

Every row above is also **implemented but not browser-verified**.

**Blocked by decisions:**
- Official averages, mentions and progression in the demo, which require an approved rules version (D02–D08).

**Not implemented:**
- Transcripts and PDF/CSV exports (documents). CLAUDE.md lists them as not to be built without a decision; this is a future feature.
- Messaging between teacher and reviewer. The only feedback channel is the return reason.
- A real student number: there is no such column; the dossier number is the record id. Adding one requires a migration and a decision.

## 4. Supervisor walkthrough

Each scenario names the account to log in with. All passwords are the one printed by the seeder.

**A. The teacher enters and submits grades** (`enseignant.demo@`)
1. On the dashboard, the "Mon enseignement" block shows "Brouillons à compléter".
2. Go to Feuilles de notes → Programmation · Examen final. Enter a grade, "absent" or "dispensé" for each student, then Soumettre and confirm.
3. If a student is left blank, the submission is refused with a message saying how many students are missing.
4. Once submitted, the sheet becomes read-only for the teacher.

**B. The student views their grades** (`etudiant.demo@`)
1. The dashboard shows "Dernières notes publiées" with Algorithmique DS 1 = 14,5, and the notice "Aucun résultat officiel".
2. Mes notes shows the published grades only. The returned exam and the draft exam never appear.
3. Use the session filter to switch between main session and resit.

**C. A returned sheet** (`enseignant.demo@`)
1. The dashboard warns that 1 sheet was returned. Click "Voir les feuilles à corriger".
2. Open Algorithmique · Examen final. The return reason is shown at the top.
3. Correct Omar Chebbi's grade, then submit again. The reason disappears.
4. Optional: log in as `admin.demo@`, take the sheet into review, approve and publish it. The student then sees the grade.

**D. Optional UE choice** (`etudiant.demo@`)
1. The dashboard shows "Actions attendues → Choix d'options".
2. In Mon parcours → Options, choose one UE. Its status becomes "Soumis".
3. The choice can be withdrawn while the period is open.
4. Validation is done by the scolarité in the programme's Options page.

**E. Resit session** (manual, `admin.demo@`, then `enseignant.demo@`, then `etudiant.demo@`)
1. As admin, open the DEMO programme → Règles académiques. Create a version with the values decided by the institution, then have it approved by a **second** account.
2. Publish all the S1 sheets, then freeze S1 in Résultats.
3. In Contrôle, create a session, register the eligible students (or let them register themselves), then move the session to Examens.
4. As the teacher: Feuilles de notes → "Sessions de contrôle en cours" → "Créer la feuille de contrôle". Only registered students appear. Enter the grades and submit.
5. As admin: publish the resit sheet, then freeze the resit results.
6. As the student: Mes notes shows the S1 result twice, "Principale" and "Contrôle". The main-session result is never replaced.

## 5. Manual browser checklist (not yet done)

- [ ] Each page in light and dark mode, and at 375 px width (tables scroll horizontally).
- [ ] Keyboard navigation: filters, "Détail" buttons (`aria-expanded`), confirmation modals.
- [ ] Submit and withdraw confirmations (`wire:confirm`) appear.
- [ ] Flux toasts after each action.
- [ ] URL filters are kept after a reload (`?statut=a_corriger`, `?matiere=…`, `?session=controle`).
- [ ] No action button appears for a role that cannot use it.

## 6. Known limitations

- Pages are rendered server-side by Livewire. Every scenario was checked through HTTP and Livewire tests, not in a browser.
- The student dashboard evaluates eligibility for open resit sessions. With very many sessions this would be slow; in practice a programme has one session per semester.
- Mon parcours runs the progression evaluation (`ProgressionService::evaluer`) to explain an undetermined state. A conclusive evaluation is never shown as a decision; it appears as "En attente de confirmation".
