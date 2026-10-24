---
paths:
  - 'app/Actions/Events/**'
---

# Events

## Keep Event writes inside current Wedding aggregate authority
Event/Rundown mutations lock the current persisted Wedding, then resolve current locking membership, then lock the scoped Event and children; compare expected_version and increment lock_version once per committed operation. Parent onboarding must be completed: Planning/In Progress/Completed permits Owner mutations, ready legacy Cancelled permits Owner reads only, and trashed/incomplete parents deny Event Management. Normalize Jakarta/offset input to UTC before assigning DATETIME; warning acknowledgment binds the proposed final aggregate and current comparator set. Preserve Task/pivot delete refusal and the separate Event lifecycle.
