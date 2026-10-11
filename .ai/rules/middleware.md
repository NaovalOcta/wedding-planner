---
paths:
  - 'app/{Actions/Auth/PermanentlyDeleteAccount.php,Http/Controllers/Settings/**,Http/Middleware/RequireLocalPasswordConfirmation.php}'
  - 'app/Http/Requests/Settings/**'
  - 'app/Jobs/CleanUpDeletedAccountProfilePhoto.php'
  - 'routes/settings.php'
  - 'bootstrap/app.php'
---

# Middleware

## Preserve credential capability and current account-deletion dependencies
For security.edit GET, retain auth, verified and active-account restrictions without requiring local-password confirmation merely to open Security. Change Password still verifies the current password; Google-only First Local Password still requires existing linked Google proof. Other sensitive endpoints retain their own authorization and confirmation rules, including native password confirmation where applicable. Preserve exact invitation cleanup for persisted owned Weddings or target inviter/recipient and unrelated survivors. Failed model persistence must not produce success. Required profile-photo cleanup must be durably inserted on the same database Connection and transaction as permanent deletion; any required enqueue failure rolls back account/dependencies/sessions, with no success. Cleanup is asynchronous, bounded and safe; never claim file deletion from enqueue. Change/Reset rotate remember credentials and globally revoke target database sessions atomically; Change invalidates native current-account reset tokens. Failed writes preserve sessions/tokens. Native AuthenticateSession rejects revived old-credential sessions. First local password requires repeat stateful same-linked Google OAuth with expiring one-use session/subject/operation proof and locked null-password revalidation; preserve sessions/identity and do not force Google password re-entry. First successful authorized commit wins; stale losers cannot overwrite or revoke again. Email dispatch failure after checked save gives truthful partial success and native resend.
