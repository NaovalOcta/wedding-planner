---
paths:
    - '{app/Http/Controllers/{ChecklistController,TaskController,ChecklistBulkDeletionController,TaskBulkDeletionController}.php,app/Http/Requests/BulkDelete*Request.php,resources/js/{components/project/checklist,pages/checklists,pages/tasks,pages/project/checklist,types/project}/**}'
---

# Project

## Preserve approved CTM bulk deletion and presentation contracts

Owner-only Checklist/Task batch deletion accepts 1-100 distinct same-Wedding IDs and must be atomic, lock the persisted Wedding and sorted resources, reauthorize, recheck selection, and refuse corrupt foreign Task references before Checklist cascades. No client-side loop of destructive requests. Progress is presentation-only: completed status count divided by ALL Tasks including cancelled; empty Checklist shows Belum ada Task without completion percentage. Keep standalone Tasks, manual lifecycle and server-owned completed_at. Row presentation permissions may reuse one Wedding update policy result because current CTM policies delegate to that same Wedding; do not add per-row authorization query loops or weaken mutation enforcement.
