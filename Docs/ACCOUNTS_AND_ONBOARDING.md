# Accounts, identity and onboarding

This document covers identity, automatic account creation, activation by invitation, password reset and the regularisation of existing data.

## Identity model

- **No separate Person table.** A student is an `Etudiant` record and a teacher is an `Enseignant` record. These records are the academic identity and the source of truth for name and e-mail.
- **`User`** is the login account. Its rights come only from `user_roles` (`App\Enums\Role` → `Permission`). The `users.role` column is frozen legacy and never read.
- **Link:** `etudiants.user_id` and `enseignants.user_id`, nullable and unique (one account per record, one record per account), `ON DELETE SET NULL`.
  - The link is written only by `CompteEtudiantService` / `CompteEnseignantService`, and is journalled.
  - It is never created by matching e-mails (D09).
- **E-mails:** the record e-mail and the account e-mail are separate fields; editing one never changes the other.
  - An account created by provisioning starts with the record's e-mail.
  - `users.email` is unique ignoring case (migration `2026_12_09_100000`).
- **Other people** (super admin, academic admin, scolarité, coordinator) have no academic record. Their accounts are created in Utilisateurs.
  - No other entity is given an account automatically. Inactive teachers are never provisioned.

## Automatic provisioning (`ProvisionnementCompteService`)

`EtudiantService::creer` and `EnseignantService::creer` provision the account **inside the record-creation transaction**. This applies to both the Livewire pages and the API.

1. The record row is locked.
2. If the record already has an account, the result is `deja_lie` and nothing changes.
3. If an account already uses the record's e-mail (ignoring case), the result is `conflit_email`:
   - nothing is linked or merged;
   - the conflict is journalled (`compte.conflit_email`);
   - the record page explains how to resolve it.
4. Otherwise a **new** account is created:
   - name = first name + last name, e-mail = the record e-mail in lower case;
   - a random 40-character password that is never sent and never shown;
   - a single role, the one matching the record (`etudiant` / `enseignant`), assigned through `RoleService`;
   - linked through the account-linking service;
   - journalled as `utilisateur.cree`, `role.attribue`, `*.compte_lie` and `compte.provisionne`;
   - an invitation is created.
5. The invitation e-mail is sent **after commit** (`DB::afterCommit`).
   - If any step fails, the record and the account are both rolled back.
   - A race on the e-mail is settled by the unique index and reported as `conflit_email`.

**Authorisation:** provisioning is triggered by whoever is allowed to create the record (`etudiants.gerer` or `structure.gerer`).
- It can only grant the role matching the record type, and only to a new account.
- It never touches an existing account. This is a technical rule and the institution should confirm it.
- From the record page, `gererCompte` allows two things for **that record's** account: creating it (for records created before this feature) and resending its invitation. The account is always derived from the record, never taken from a parameter.

## Invitation and activation (`InvitationCompteService`)

- **Token:** 256 bits (`random_bytes(32)`, hex). Only its SHA-256 hash is stored (`invitations_compte.jeton_hash`). The clear token exists only in memory while it is being sent and is never journalled.
- **Expiry:** `scolarite.invitations.expiration_heures` (env `INVITATION_EXPIRATION_HEURES`, default 168 h = 7 days). This is a technical default for the institution to confirm, and it is separate from password reset (`auth.passwords.users.expire`, 60 min, unchanged).
- **At most one pending invitation per account**, enforced by a partial unique index. Creating or resending an invitation revokes the previous one.
- **E-mail** (`InvitationCompteNotification`):
  - French text, no password;
  - link built from `app.url` rather than the request host, so the `Host` header cannot redirect it;
  - shows the expiry date;
  - sent synchronously so the real transport result is recorded: `envoyee_le`, or `echec_envoi_le` plus the exception class (journalled as `compte.invitation_echec`).
  - **Retry = resend**, which issues a new token.
- **Activation page:** `GET|POST /activation/{jeton}`, guests only, `throttle:activation` (10 requests per minute per IP).
  - An unknown, malformed, expired, used or revoked token, or a disabled account, all get the same message. Nothing reveals whether an account exists.
  - The page shows the holder's name and login e-mail.
  - The password follows `Password::defaults()` and must be confirmed.
  - Activation runs under a lock: the account gets its password, `active_le`, `email_verified_at` (set if empty) and the invitation is marked `acceptee_le`; other invitations are revoked; it is journalled as `compte.active`.
  - The user is redirected to the login page and is **not** logged in automatically.
- **A token activates only its own account.** Account ids or e-mails sent in the form are ignored.

**Statuses** (`InvitationCompte::statut()`, `User::etatAcces()`):

| Status | Meaning |
|---|---|
| `en_attente` | Invitation sent and not expired |
| `echec_envoi` | Sending failed |
| `expiree` | Past its expiry date |
| `acceptee` | Account activated with it |
| `revoquee` | Replaced, revoked, or invalidated by an e-mail change or deactivation |
| `active` | Account has `active_le` |
| `desactive` | Account disabled |
| `non_suivi` | Account created before invitations existed and not logged in since |

## Password reset (unchanged, separate)

- Fortify handles it (`/forgot-password`, `/reset-password/{token}`): 60-minute tokens, single use, one request per minute.
- A successful reset also marks the account as activated (`constaterActivation`, origin `reinitialisation`) and revokes pending invitations. It never creates or modifies an academic record.
- In the account page the actions are separate: "Renvoyer l'invitation" for non-activated accounts, and "Envoyer un lien de réinitialisation" for activated or legacy accounts.
- The first successful login of a legacy account marks it as activated (origin `connexion`) and records `derniere_connexion_le`.

## Lifecycle rules (fixes in this phase)

| Event | Behaviour |
|---|---|
| Account e-mail changed | Sessions closed (existing behaviour) and the **pending invitation revoked**, since it went to the old address. |
| Account disabled | Sessions closed, pending invitation revoked, login refused, activation refused. Academic records and history are kept. |
| Account re-enabled | An invitation can be sent again. |
| Student record deleted (only allowed without grades) | The account is kept (never deleted) and its pending invitation revoked. The account then appears in Régularisation ("sans fiche"). |
| Self-deletion (Settings) | Refused for an account linked to a student or teacher record, and the button is hidden. Previously it unlinked the record silently. |
| Teacher record deactivated | Account unchanged (audited, not modified). The teacher scope already requires an active record. Whether the account should be disabled too is an **institutional decision**. |
| Record e-mail changed | Account e-mail unchanged (the existing rule that each record owns its e-mail). Divergence is allowed and not synchronised. |

## Regularising existing data

The command `php artisan comptes:reconcilier` shows a report only. With `--provisionner` it creates the safe accounts. The page **Utilisateurs → Régularisation** shows the same report with actions.

- **Automatic (safe):** student records without an account, and active teacher records without an account, whose e-mail no account uses. Each gets its own transaction and an invitation.
- **Human decision, shown and never resolved automatically:**
  - **E-mail already used by an account:** link explicitly from the record if it is the same person (the account must have the role), or correct one of the addresses.
  - **Student or teacher account without a record:** link it, remove the role, or disable it.
  - **Record linked to an account without the matching role:** add the role through Utilisateurs (anti-escalation rules apply).
  - **Record linked to a disabled account:** information only.
  - **Never-activated accounts:** resend the invitation.
- Never: merging, matching by e-mail, choosing between duplicates, removing roles, overwriting a password, or deleting a record or an account.

**Read-only check of the development database (2026-12-07), before migration:**
- 12 students and 3 teachers without an account;
- 1 student whose e-mail is already used by an account (conflict to resolve by a person);
- 3 student-role accounts and 1 teacher-role account with no record;
- no case-insensitive duplicate e-mails among accounts, so the migration's unique index can be created.

## Administration interface

- **Student and teacher creation forms:** the account is created automatically. The message after creation reports the real outcome: account created and invitation sent, sending failed, or e-mail conflict.
- **Record pages** (account card): activation status, "Créer le compte et envoyer l'invitation" (older records), "Renvoyer l'invitation", conflict explanation, explicit linking and unlinking.
- **Utilisateurs:**
  - columns: academic identity (or "Fiche non liée"), roles, access status (activation, invitation, last login);
  - filters: role, status, activation (activated, never activated, invitation pending, invitation expired, sending failed).
- **User page:** activation and invitation details; resend and revoke invitation (`UserPolicy::gererInvitation` = `utilisateurs.gerer`, and never one's own account); linked student or teacher record; account history including invitation events.

## Mail configuration and deployment

- **Required:** `APP_URL` set to the public HTTPS URL (invitation links use it), plus a working `MAIL_*` configuration.
  - With `MAIL_MAILER=log`, e-mails go to the log and count as "sent". Check the transport before going live.
  - Optional: `INVITATION_EXPIRATION_HEURES`.
- **Migration `2026_12_09_100000_create_invitations_compte_table` (pending, not executed):**
  - adds `invitations_compte`, `users.active_le`, `users.derniere_connexion_le` and the `users_email_lower_unique` index;
  - refuses to run if case-insensitive duplicate account e-mails exist;
  - this code requires it: the user and record pages read the new columns.
  - Take and check a backup before running it (Milestone 11 procedure).
- **After migrating:** `php artisan comptes:reconcilier` (report), then `--provisionner` once mail delivery has been checked. Resolve the conflicts listed in Régularisation.

## Development testing

- Use Mailpit or Mailhog (`MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, as in the local `.env`) or `MAIL_MAILER=log`.
- Create a student from Étudiants, open the e-mail, follow the link, choose a password, then log in. The student lands on their area with the `etudiant` role.
- Tests: `tests/Feature/Comptes/CycleVieCompteTest.php` (20 tests). Mail failure is simulated with an SMTP transport on port 1 (a real failure, not a mock).
