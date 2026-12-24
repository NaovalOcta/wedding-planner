---
paths:
    - app/Models/Checklist.php
---

# Models

## Use Checklist title after the historical rename

The canonical Checklist field is title across fillable attributes, validation, serialized props, Task selector projections and factories. Preserve the historical name-to-title migration and its pre-migration fixtures; do not create a reverse rename or a name alias without a consumer transition decision. Checklist deletion cascades linked Tasks, while standalone Tasks survive.
