---
paths:
  - app/Console/Commands/DeleteExpiredAccounts.php
---

# Commands

## Persist fair progress for bounded account deletion
Account retention processing uses hourly UTC scheduling, a database cache atomic lock and a persistent primary-key sweep cursor with a fixed upper ID. Advance progress before each attempt, including failures, so permanently refusing candidates cannot occupy every batch forever. At most 100 candidates are attempted per invocation; use a shared persistent database cache on all scheduler nodes. Keep failures sanitized and never execute deletion against real accounts during verification.
