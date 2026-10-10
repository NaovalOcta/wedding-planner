---
paths:
  - 'app/{Actions/Auth/PermanentlyDeleteAccount.php,Jobs/CleanUpDeletedAccountProfilePhoto.php}'
---

# Actions Auth

## Fail closed before deletion and refuse unsafe cleanup after commit
APPROVED — Pre-commit Fail-Closed; Post-Commit Unsafe Cleanup Refusal: unsafe/malformed/shared profile targets reject account deletion with rollback and preserved sessions/dependencies. A worker encountering unsafe/shared/replaced targets never deletes them and immediately fails through restricted native failed-job operations; transient storage failures retain bounded retries. This is separate from APPROVED — Rollback on Required Cleanup Job Enqueue Failure, which preserves account data when durable transactional job insertion fails.
