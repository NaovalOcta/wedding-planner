---
paths:
    - app/Http/Controllers/ChecklistController.php
---

# Controllers

## Refuse corrupt Task grouping before Checklist cascades

The Checklist foreign key cascades Task deletion but does not enforce matching Wedding IDs. Before deleting a Checklist, lock and reauthorize its persisted Wedding and Checklist, and reject any Task referencing it from a different Wedding. Shared manual/automatic account deletion must likewise refuse foreign Task references before deleting owned Checklists; roll back dependencies, sessions and the durable photo-cleanup job without repairing or deleting corrupt foreign data.
