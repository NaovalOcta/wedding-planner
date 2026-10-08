---
paths:
  - 'app/{Actions/Auth/PermanentlyDeleteAccount.php,Http/Controllers/Settings/**,Http/Middleware/RequireLocalPasswordConfirmation.php}'
---

# Middleware

## Preserve credential capability and current account-deletion dependencies
Settings security confirmation delegates to Laravel RequirePassword only for users with an existing local password; Google-only users must be able to reach Set Local Password without confirming a nonexistent password. Mutations must not flash success if model persistence returns false. Permanent account deletion must remove wedding_invitations referencing the account as inviter/recipient or its owned Weddings inside the existing transaction before deleting RESTRICT parents; preserve unrelated invitations and foreign Weddings.
